# ------------------------------------------------------------------
# Makefile — commandes de développement et de test
# ------------------------------------------------------------------
#
# Fonctionne en deux modes :
#   - Local : les commandes PHP s'exécutent dans Docker Compose
#   - CI    : les commandes PHP s'exécutent directement (CI=true)
#
# Usage :
#   make setup-test    Bootstrap complet (Docker + DB + fixtures)
#   make test          Tous les tests PHPUnit
#   make test-unit     Tests unitaires (sans DB)
#   make test-integration  Tests d'intégration (Kernel + DB)
#   make test-func     Tests fonctionnels (HTTP + DB)
#   make test-coverage Tous les tests + couverture (var/coverage/)
#   make lint          Analyse statique PHPStan
#   make test-e2e      Tests Cypress E2E (hors OIDC)
#   make clean         Arrête les conteneurs et supprime les volumes
#
# ------------------------------------------------------------------

# ---- Mode CI vs Local ------------------------------------------------
# Cypress version — doit correspondre à package.json
CYPRESS_VERSION      ?= 13.6.4
CYPRESS_BASE_URL     ?= http://membres.yourcoop.local:8000
CYPRESS_KEYCLOAK_URL ?= http://localhost:8080
# HTTP API of the mailcatcher that receives the mails of the E2E application
CYPRESS_MAILCATCHER_URL ?= http://localhost:1080

# Coverage of the lines changed by a pull request (see `make diff-coverage`)
DIFF_COVER_COMPARE_BRANCH ?= origin/main
DIFF_COVER_THRESHOLD      ?= 70

ifdef CI
  EXEC        :=
  _DOCKER_DEP :=
  CYPRESS_CMD  = CYPRESS_BASE_URL=$(CYPRESS_BASE_URL) \
                 CYPRESS_KEYCLOAK_URL=$(CYPRESS_KEYCLOAK_URL) \
                 CYPRESS_MAILCATCHER_URL=$(CYPRESS_MAILCATCHER_URL) \
                 npx cypress run
else
  COMPOSE     := $(shell docker compose version >/dev/null 2>&1 && echo "docker compose" || echo "docker-compose")
  EXEC        := $(COMPOSE) exec -T php
  _DOCKER_DEP := up
  CYPRESS_CMD  = docker run --rm --network host \
                 -v $(CURDIR):/e2e -w /e2e \
                 -e CYPRESS_BASE_URL=$(CYPRESS_BASE_URL) \
                 -e CYPRESS_KEYCLOAK_URL=$(CYPRESS_KEYCLOAK_URL) \
                 -e CYPRESS_MAILCATCHER_URL=$(CYPRESS_MAILCATCHER_URL) \
                 cypress/included:$(CYPRESS_VERSION)
endif

.PHONY: help check-docker check-hosts setup-test \
        test test-unit test-integration test-func test-coverage diff-coverage lint \
        test-e2e test-e2e-main test-e2e-shift test-e2e-membership test-e2e-oidc \
        npm-install encore-build encore-stubs \
        db-reset db-migrate db-fixtures db-fixtures-load \
        db-export-anon db-verify-anon test-anon \
        env-ci env-ci-oidc serve \
        up down clean cache-clear

help: ## Affiche cette aide
	@grep -E '^[a-zA-Z0-9_-]+:.*## ' $(MAKEFILE_LIST) | sort | \
		awk 'BEGIN {FS = ":.*## "}; {printf "  \033[36m%-22s\033[0m %s\n", $$1, $$2}'

# ------------------------------------------------------------------
# Prérequis
# ------------------------------------------------------------------

check-docker: ## Vérifie que Docker est accessible
	@command -v docker >/dev/null 2>&1 || \
		{ echo "❌ Docker introuvable. Installe docker.io."; exit 1; }
	@docker info >/dev/null 2>&1 || \
		{ echo "❌ Impossible de contacter le daemon Docker."; \
		  echo "   sudo usermod -aG docker \"\$$USER\" puis ouvre un nouveau terminal."; exit 1; }

check-hosts: ## Vérifie que membres.yourcoop.local est dans /etc/hosts
	@grep -qE '^\s*127\.0\.0\.1\s+.*membres\.yourcoop\.local' /etc/hosts || \
		{ echo "❌ membres.yourcoop.local absent de /etc/hosts"; \
		  echo "   echo '127.0.0.1 membres.yourcoop.local' | sudo tee -a /etc/hosts"; exit 1; }

# ------------------------------------------------------------------
# Fichiers de configuration (local uniquement)
# ------------------------------------------------------------------

# L'étape `test` du Dockerfile ajoute pcov ; le .dist (dev) reste sans.
compose.yaml:
	@sed -e '/^version:/d' \
	     -e 's|^\(\s*\)dockerfile: \.docker/Dockerfile$$|&\n\1target: test|' \
	     -e 's|^\(\s*\)- \./mysql:/var/lib/mysql|\1- db_data:/var/lib/mysql|' \
	     docker-compose.symfony_server.yml.dist > compose.yaml
	@echo "✔ compose.yaml créé (version retirée, volume nommé db_data)"

.env:
	@cp .env.dist .env
	@echo "✔ .env créé depuis .env.dist"

.env.test.local:
	@echo 'DATABASE_URL="mysql://root:secret@database:3306/symfony?serverVersion=5.7&charset=utf8mb4"' > .env.test.local
	@echo "✔ .env.test.local créé"

# ------------------------------------------------------------------
# Docker (local uniquement)
# ------------------------------------------------------------------

up: check-docker compose.yaml .env .env.test.local ## Démarre les conteneurs
	$(COMPOSE) build php
	$(COMPOSE) up -d database php mailcatcher
	@echo "Attente de MariaDB..."
	@for i in $$(seq 1 30); do \
		$(COMPOSE) exec -T database mysqladmin ping -h localhost -u root -psecret --silent >/dev/null 2>&1 && break; \
		sleep 1; \
	done

down: ## Arrête les conteneurs
	$(COMPOSE) down

clean: ## Arrête les conteneurs et supprime volumes + fichiers générés
	$(COMPOSE) down -v 2>/dev/null || true
	rm -f compose.yaml .env .env.test.local
	rm -rf public/build
	@echo "✔ Nettoyé"

# ------------------------------------------------------------------
# Dépendances & assets
# ------------------------------------------------------------------

# Prérequis composer.json/composer.lock : en CI, le vendor/ restauré du cache
# peut dater d'un autre lock, et sans eux make le jugerait à jour.
vendor: composer.json composer.lock $(_DOCKER_DEP)
	$(EXEC) composer install --no-interaction --prefer-dist
	@touch vendor

npm-install: ## Installe les paquets NPM
	npm ci

encore-build: ## Build les assets front-end (production)
	./node_modules/.bin/encore production --progress

encore-stubs: ## Crée des stubs Webpack Encore (évite les 500 en test)
	@mkdir -p public/build
	@test -f public/build/entrypoints.json || \
		echo '{"entrypoints":{"app":{"js":[],"css":[]}}}' > public/build/entrypoints.json
	@test -f public/build/manifest.json || \
		echo '{}' > public/build/manifest.json

# ------------------------------------------------------------------
# Base de données
# ------------------------------------------------------------------

# Le schéma est reconstruit en rejouant les migrations, comme le font la CI
# et la production, et non avec doctrine:schema:create qui le déduit des
# mappings d'entités. Les deux ne produisent pas le même schéma : par
# exemple view_abstract_registration est une vue SQL côté migrations, mais
# une table ordinaire côté schema:create. Ne pas revenir en arrière : un
# schéma local divergent laisse passer des bugs de migration jusqu'en CI.
db-reset: vendor ## Drop + recreate le schéma de test (en rejouant les migrations)
	$(EXEC) php bin/console --env=test doctrine:database:drop --force --if-exists
	$(EXEC) php bin/console --env=test doctrine:database:create
	@$(MAKE) --no-print-directory db-migrate

db-migrate: ## Exécute les migrations Doctrine (env test)
	$(EXEC) php bin/console --env=test doctrine:migrations:migrate --no-interaction

db-fixtures: db-reset ## Reset DB + charge les fixtures
	$(EXEC) php bin/console --env=test doctrine:fixtures:load --no-interaction

db-fixtures-load: ## Charge les fixtures (sans reset DB)
	$(EXEC) php bin/console --env=test doctrine:fixtures:load --no-interaction

# ------------------------------------------------------------------
# Setup complet (local)
# ------------------------------------------------------------------

setup-test: check-hosts vendor encore-stubs db-fixtures cache-clear ## Bootstrap complet de l'environnement de test
	@echo ""
	@echo "✅ Environnement de test prêt."
	@echo "  make test          Tous les tests"
	@echo "  make test-unit     Unitaires (sans DB)"
	@echo "  make test-integration  Intégration (DB)"
	@echo "  make test-func     Fonctionnels (DB)"
	@echo "  make lint          Outils de linting"
	@echo "  make test-e2e      Cypress E2E"

# ------------------------------------------------------------------
# Tests PHPUnit
# ------------------------------------------------------------------

test: ## Tous les tests PHPUnit
	$(EXEC) composer test

# Chaque test qui démarre le Kernel tourne dans une transaction annulée à sa
# fin (tests/PHPUnit/DatabaseIsolationExtension.php) : l'ordre des tests ne
# change rien à l'état de la base qu'ils voient.

test-unit: ## Tests unitaires (TestCase pur, sans DB)
	$(EXEC) composer test-unit

test-integration: ## Tests d'intégration (KernelTestCase + DB : repositories, DQL)
	$(EXEC) composer test-integration

test-func: ## Tests fonctionnels (HTTP + DB, fixtures par classe)
	$(EXEC) composer test-functional

test-coverage: ## Tous les tests + couverture (HTML, Clover, texte) dans var/coverage/
	$(EXEC) composer test-coverage

# Coverage of the lines this branch changes, read from the Cobertura report
# of `make test-coverage` (diff-cover does not read PHPUnit's Clover). Fails
# below DIFF_COVER_THRESHOLD % of the changed executable lines of src/.
# Needs diff-cover (pip install diff-cover==9.2.0) and
# DIFF_COVER_COMPARE_BRANCH fetched, and runs on the host: the report must
# have been generated in this checkout (see tests/tools/diff-coverage.sh).
# The report is also written as Markdown in var/coverage/diff-coverage.md.
diff-coverage: ## Couverture des lignes modifiées vs DIFF_COVER_COMPARE_BRANCH (seuil DIFF_COVER_THRESHOLD)
	@./tests/tools/diff-coverage.sh var/coverage/cobertura.xml \
		$(DIFF_COVER_COMPARE_BRANCH) $(DIFF_COVER_THRESHOLD) var/coverage/diff-coverage.md

# ------------------------------------------------------------------
# Analyse statique
# ------------------------------------------------------------------

lint: warmup phpstan cs-fixer-check ## Analyse PHPStan

warmup:
	$(EXEC) php bin/console cache:warmup --env=dev

phpstan:
	$(EXEC) php vendor/bin/phpstan analyse src

phpstan-generate-baseline:
	$(EXEC) php vendor/bin/phpstan analyse src --generate-baseline

cs-fixer-check:
	$(EXEC) php vendor/bin/php-cs-fixer check

cs-fixer-fix:
	$(EXEC) php vendor/bin/php-cs-fixer fix

# ------------------------------------------------------------------
# Tests Cypress E2E
# ------------------------------------------------------------------

# Database reset between specs: the specs that write to the database (see
# the "MODIFIES DATABASE" header) leave it in a state the next run cannot
# start from. Every spec file therefore starts from freshly loaded fixtures
# (same FIXTURES_SEED, hence the same data), and each file is run by its own
# Cypress process. Tests of one file share its state, in file order.
# The reset lives here rather than in a cy.task because, outside CI, Cypress
# runs in a container that has neither PHP nor the Docker socket.
# A failing spec does not stop the others; the target fails at the end.
define run_e2e_specs
	@rc=0; \
	for spec in $$(find $(1) -name '*.cy.js' | sort); do \
		echo "==> $$spec"; \
		$(MAKE) --no-print-directory db-fixtures-load || exit 1; \
		$(CYPRESS_CMD) --spec "$$spec" || rc=1; \
	done; \
	exit $$rc
endef

test-e2e: test-e2e-main test-e2e-shift test-e2e-membership ## Tous les tests Cypress (hors OIDC)

test-e2e-main: ## Cypress — tests login
	$(call run_e2e_specs,cypress/e2e/login)

test-e2e-shift: ## Cypress — tests créneaux
	$(call run_e2e_specs,cypress/e2e/shift)

test-e2e-membership: ## Cypress — tests adhésion
	$(call run_e2e_specs,cypress/e2e/membership)

test-e2e-oidc: ## Cypress — tests OIDC / Keycloak
	$(call run_e2e_specs,cypress/e2e/keycloak)

# ------------------------------------------------------------------
# Export anonymisé de la base
# ------------------------------------------------------------------
#
# L'export refuse de livrer un fichier tant qu'il n'a pas franchi trois
# contrôles bloquants : couverture du schéma par le manifeste, scan du
# dump produit, et restauration de ce dump. Voir doc/anonymized-export.md
#
# DATABASE_URL doit pointer sur la base source ; elle est uniquement lue.

ANON_OUTPUT ?= var/export/anonymized-$(shell date +%Y%m%d-%H%M%S).sql
ANON_INPUT  ?=
ANON_DUMP   ?=

db-export-anon: ## Produit un dump anonymisé et vérifié (ANON_OUTPUT=, ANON_INPUT=)
	@mkdir -p $(dir $(ANON_OUTPUT))
	./bin/export-anonymized-db.sh \
		--output $(ANON_OUTPUT) \
		$(if $(ANON_INPUT),--input $(ANON_INPUT),)

db-verify-anon: ## Vérifie un dump SQL déjà existant (ANON_DUMP=chemin.sql)
	@test -n "$(ANON_DUMP)" || { echo "Usage: make db-verify-anon ANON_DUMP=chemin.sql"; exit 1; }
	$(EXEC) php bin/console app:anonymize:verify $(ANON_DUMP)

test-anon: ## Tests du dispositif d'anonymisation (unitaires + fonctionnels + script)
	$(EXEC) php vendor/bin/phpunit tests/Unit/Anonymization
	$(EXEC) php vendor/bin/phpunit tests/Functional/Anonymization
	./tests/bin/export-anonymized-db-test.sh
	./tests/bin/dump-sanitize-test.sh
	./tests/bin/check-privileges-test.sh
	./tests/bin/export-anonymized-db-view-restore-test.sh

# ------------------------------------------------------------------
# Helpers CI
# ------------------------------------------------------------------

# INSTANCE=scopeli : les tests tournent avec les réglages de .env.scopeli.dist,
# chargés par-dessus .env.test (Symfony lit .env.test.local en dernier).
env-ci: ## Configure l'environnement CI (INSTANCE=scopeli : réglages d'une instance)
	cp .env.test .env
	$(if $(INSTANCE),cp .env.$(INSTANCE).dist .env.test.local)

env-ci-oidc: env-ci ## Configure l'environnement CI pour OIDC
	cp .env.oidc.test .env.test

serve: ## Démarre le serveur Symfony (CI / host)
	symfony server:start --no-tls -d --port=8000

# ------------------------------------------------------------------
# Utilitaires
# ------------------------------------------------------------------

cache-clear: ## Vide le cache Symfony (env test)
	$(EXEC) php bin/console cache:clear --env=test
