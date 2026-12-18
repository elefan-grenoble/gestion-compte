<?php

namespace App\Env;

/**
 * Secrets given as files, as Docker Compose and Docker Swarm mount them
 * (/run/secrets/...): NAME_FILE holds the path of the file whose content is
 * the value of NAME. Same convention as the official images (MariaDB,
 * PostgreSQL...).
 *
 * Read by config/bootstrap.php before the .env files, which never override a
 * variable that is already set: a file takes precedence over the .env.
 */
class SecretFiles
{
    /**
     * Closed list: some variables already end with _FILE without holding a
     * secret (SSL_CERT_FILE, read by OpenSSL), and under php-fpm $_SERVER
     * also holds the request headers.
     */
    public const NAMES = [
        'APP_SECRET',
        'DATABASE_URL',
        'MAILER_DSN',
        'OIDC_CLIENT_SECRET',
        'SWIPE_CARD_SECRET',
        'HELLOASSO_CLIENT_SECRET',
        'IGLOOHOME_CLIENT_SECRET',
        'SUPER_ADMIN_INITIAL_PASSWORD',
        'LOGGING_MATTERMOST_URL',
    ];

    /**
     * @param array<string, mixed> $environment the environment, before the .env files are loaded
     * @param list<string>         $names       the variables that may be given as files
     *
     * @return array<string, string> the value of each variable given as a file, by name
     *
     * @throws \RuntimeException when a file cannot be read or is empty, or when a variable is given both ways
     */
    public static function read(array $environment, array $names = self::NAMES): array
    {
        $values = [];
        foreach ($names as $name) {
            $file = $environment[$name . '_FILE'] ?? '';
            if (!is_string($file) || '' === $file) {
                continue;
            }
            if ('' !== ($environment[$name] ?? '')) {
                throw new \RuntimeException(sprintf('%1$s and %1$s_FILE ("%2$s") are both set: give only one of them.', $name, $file));
            }
            $content = is_file($file) && is_readable($file) ? file_get_contents($file) : false;
            if (false === $content) {
                throw new \RuntimeException(sprintf('%s_FILE: "%s" is missing, not a file or not readable.', $name, $file));
            }
            // Editors and `echo` end the file with a newline that is not part of the secret
            $value = rtrim($content, "\r\n");
            // An empty value would also hide the one of the .env, which is not loaded over it
            if ('' === $value) {
                throw new \RuntimeException(sprintf('%s_FILE: "%s" is empty.', $name, $file));
            }
            $values[$name] = $value;
        }

        return $values;
    }
}
