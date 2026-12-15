<?php

namespace App\Tests\Functional\Controller;

use App\Entity\AutomaticMailSetting;
use App\Mail\AutomaticMailCatalog;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Security\ChecksRoleAccess;
use App\Tests\Support\Security\RoleMatrix;

/**
 * The admin pages of the automatic mails: the description of each one, and
 * for the process managers its settings (enabled, subject, body).
 *
 * @internal
 */
class AutomaticMailControllerTest extends FunctionalTestCase
{
    use ChecksRoleAccess;

    private const EDIT = '/admin/mails/automatiques/pre-membership-invite/modifier';

    private const SWITCH = '//form[contains(@action, "/pre-membership-invite/envoi")]';

    /** A mail empty and disabled by default. */
    private const NEW_EDIT = '/admin/mails/automatiques/beneficiary-no-longer-new/modifier';

    private const NEW_SWITCH = '//form[contains(@action, "/beneficiary-no-longer-new/envoi")]';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testTheListShowsEveryMailByCategory(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/mails/automatiques/');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $text = $crawler->filterXPath('//main')->count() ? $crawler->filterXPath('//main')->text() : $crawler->text();
        foreach ((new AutomaticMailCatalog())->all() as $mail) {
            $this->assertStringContainsString($mail->getLabel(), $text);
        }
        $this->assertSame(count(AutomaticMailCatalog::CATEGORIES), $crawler->filterXPath('//h5')->count());
    }

    /**
     * @dataProvider codes
     */
    public function testEachMailIsDescribedAndPreviewed(string $code): void
    {
        $client = $this->loginAs('admin');
        $mail = (new AutomaticMailCatalog())->find($code);

        $crawler = $client->request('GET', '/admin/mails/automatiques/' . $code);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString($mail->getSubject(), $crawler->text());
        $failed = $crawler->filterXPath('//p[contains(@class, "red-text")][contains(., "aperçu")]');
        $this->assertSame(0, $failed->count(), 'The preview failed: ' . $failed->text(''));
        if (!$mail->isEnabledByDefault()) {
            // empty until written in the admin
            $this->assertStringContainsString('pas encore de contenu', $crawler->text());
            $this->assertStringContainsString('Pas encore de sujet', $crawler->text());

            return;
        }
        $preview = $crawler->filterXPath('//iframe')->attr('srcdoc');
        $this->assertNotEmpty(trim(strip_tags((string) $preview)));
    }

    /**
     * @return array<string, array{string}>
     */
    public function codes(): array
    {
        $codes = [];
        foreach (array_keys((new AutomaticMailCatalog())->all()) as $code) {
            $codes[$code] = [$code];
        }

        return $codes;
    }

    public function testTheShiftReminderPreviewUsesTheTextOfTheCoop(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', '/admin/mails/automatiques/shift-reminder');

        $this->assertStringContainsString('Camille', (string) $crawler->filterXPath('//iframe')->attr('srcdoc'));
    }

    public function testAnUnknownMailIsNotFound(): void
    {
        $client = $this->loginAs('admin');

        $client->request('GET', '/admin/mails/automatiques/nope');

        $this->assertSame(404, $client->getResponse()->getStatusCode());
    }

    /**
     * The user managers (mail history) and the process managers (Contenus)
     * read the pages; only the process managers change the mails.
     *
     * @dataProvider roles
     */
    public function testAccessByRole(string $role): void
    {
        $reads = RoleMatrix::reaches($role, 'ROLE_USER_MANAGER') || RoleMatrix::reaches($role, 'ROLE_PROCESS_MANAGER');
        $edits = RoleMatrix::reaches($role, 'ROLE_PROCESS_MANAGER');

        $this->assertRouteAccessForRole('admin_automatic_mail_index', $role, $reads ? RoleMatrix::GRANTED : RoleMatrix::DENIED);
        static::ensureKernelShutdown();
        $client = $this->assertRouteAccessForRole('admin_automatic_mail_show', $role, $reads ? RoleMatrix::GRANTED : RoleMatrix::DENIED, ['code' => 'shift-reminder']);
        if ($reads) {
            $this->assertSame($edits, false !== strpos((string) $client->getResponse()->getContent(), '/shift-reminder/modifier'), 'The "Modifier" button is for the process managers.');
        }
        static::ensureKernelShutdown();
        $client = $this->assertRouteAccessForRole('admin_automatic_mail_index', $role, $reads ? RoleMatrix::GRANTED : RoleMatrix::DENIED);
        if ($reads) {
            $this->assertSame($edits, false !== strpos((string) $client->getResponse()->getContent(), '/shift-reminder/envoi'), 'The switches are for the process managers.');
        }
        static::ensureKernelShutdown();
        $this->assertRouteAccessForRole('admin_automatic_mail_edit', $role, $edits ? RoleMatrix::GRANTED : RoleMatrix::DENIED, ['code' => 'shift-reminder']);
        static::ensureKernelShutdown();
        $this->assertRouteAccessForRole('admin_automatic_mail_toggle', $role, $edits ? RoleMatrix::GRANTED : RoleMatrix::DENIED, ['code' => 'shift-reminder']);
    }

    /**
     * @return array<string, array{string}>
     */
    public function roles(): array
    {
        return array_combine(RoleMatrix::ROLES, array_map(static function (string $role): array {
            return [$role];
        }, RoleMatrix::ROLES));
    }

    public function testTheEditFormStartsFromTheTemplateOfTheCode(): void
    {
        $client = $this->loginAs('admin');

        $crawler = $client->request('GET', self::EDIT);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('{{ register_url }}', $crawler->filterXPath('//textarea')->text());
        $this->assertSame('checked', $crawler->filterXPath('//input[@type="checkbox"]')->attr('checked'));
    }

    public function testDisablingAMailKeepsItsContent(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::EDIT)->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[enabled]']->untick();

        $client->submit($form);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/mails/automatiques/pre-membership-invite'));
        $setting = $this->settingOf('pre-membership-invite');
        $this->assertNotNull($setting);
        $this->assertFalse($setting->isEnabled());
        // the body of the code, unchanged: the mail keeps following the code
        $this->assertNull($setting->getBody());
        $this->assertNull($setting->getSubject());

        $crawler = $client->followRedirect();
        $this->assertStringContainsString('ce mail ne part plus', $crawler->text());
        $this->assertCount(1, $client->request('GET', '/admin/mails/automatiques/')->filterXPath('//tr[.//a[contains(@href, "/pre-membership-invite")]]//small[contains(., "désactivé")]'));
    }

    public function testTheSwitchOfTheListDisablesThenEnablesAMail(): void
    {
        $client = $this->loginAs('admin');
        $crawler = $client->request('GET', '/admin/mails/automatiques/');

        $client->submit($crawler->filterXPath(self::SWITCH)->form());

        $this->assertTrue($client->getResponse()->isRedirect('/admin/mails/automatiques/'));
        $this->assertFalse($this->settingOf('pre-membership-invite')->isEnabled());
        $crawler = $client->followRedirect();
        $this->assertStringContainsString('ne part plus', $crawler->text());
        $this->assertNull($crawler->filterXPath(self::SWITCH . '//input[@type="checkbox"]')->attr('checked'));

        $client->submit($crawler->filterXPath(self::SWITCH)->form());

        // enabled with the mail of the code: nothing left to store
        $this->assertNull($this->settingOf('pre-membership-invite'));
    }

    public function testTheSwitchOfAMailKeepsItsChangedContent(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::EDIT)->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[subject]'] = 'Autre sujet';
        $client->submit($form);
        $crawler = $client->followRedirect();

        $client->submit($crawler->filterXPath(self::SWITCH)->form());
        $this->assertTrue($client->getResponse()->isRedirect('/admin/mails/automatiques/pre-membership-invite'));
        $this->assertFalse($this->settingOf('pre-membership-invite')->isEnabled());
        $client->submit($client->followRedirect()->filterXPath(self::SWITCH)->form());

        $setting = $this->settingOf('pre-membership-invite');
        $this->assertTrue($setting->isEnabled());
        $this->assertSame('Autre sujet', $setting->getSubject());
    }

    public function testAMandatoryMailHasNoSwitch(): void
    {
        $client = $this->loginAs('admin');
        $crawler = $client->request('GET', '/admin/mails/automatiques/');
        $this->assertCount(0, $crawler->filterXPath('//form[contains(@action, "/password-reset/envoi")]'));
        $token = $crawler->filterXPath(self::SWITCH . '//input[@name="_token"]')->attr('value');

        $client->request('POST', '/admin/mails/automatiques/password-reset/envoi', ['_token' => $token, 'enabled' => '0']);

        $this->assertNull($this->settingOf('password-reset'));
    }

    public function testTheSwitchNeedsTheTokenOfTheForm(): void
    {
        $client = $this->loginAs('admin');

        $client->request('POST', '/admin/mails/automatiques/pre-membership-invite/envoi', ['_token' => 'forged', 'enabled' => '0']);

        $this->assertNull($this->settingOf('pre-membership-invite'));
    }

    public function testThePreviewShowsTheChangesWithoutSavingThem(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::EDIT)->selectButton('Aperçu')->form();
        $form['automatic_mail_setting[subject]'] = 'Viens finir ton inscription, {{ project_name }}';
        $form['automatic_mail_setting[body]'] = '<p>Le lien : {{ register_url }}</p>';

        $crawler = $client->submit($form);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('Viens finir ton inscription, ' . static::$container->getParameter('project_name'), $crawler->text());
        $this->assertStringContainsString('<p>Le lien : https://example.org/…</p>', (string) $crawler->filterXPath('//iframe')->attr('srcdoc'));
        $this->assertNull($this->settingOf('pre-membership-invite'));
    }

    public function testSavingAChangedSubjectAndBody(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::EDIT)->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[subject]'] = 'Viens finir ton inscription';
        $form['automatic_mail_setting[body]'] = '<p>Le lien : {{ register_url }}</p>';

        $client->submit($form);

        $setting = $this->settingOf('pre-membership-invite');
        $this->assertTrue($setting->isEnabled());
        $this->assertSame('Viens finir ton inscription', $setting->getSubject());
        $this->assertSame('<p>Le lien : {{ register_url }}</p>', $setting->getBody());
        $this->assertSame('admin', $setting->getUpdatedBy()->getUsername());

        $crawler = $client->followRedirect();
        $this->assertStringContainsString('Sujet et contenu modifiés', $crawler->text());
        $this->assertStringContainsString('Viens finir ton inscription', $crawler->text());
        $this->assertStringContainsString('<p>Le lien : https://example.org/…</p>', (string) $crawler->filterXPath('//iframe')->attr('srcdoc'));
    }

    public function testABodyThatDoesNotRenderIsNotSaved(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::EDIT)->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[body]'] = '<p>{% if %}</p>';

        $crawler = $client->submit($form);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('Le mail ne s\'affiche pas', $crawler->text());
        $this->assertNull($this->settingOf('pre-membership-invite'));
    }

    public function testAMandatoryMailCannotBeDisabled(): void
    {
        $client = $this->loginAs('admin');
        $crawler = $client->request('GET', '/admin/mails/automatiques/password-reset/modifier');
        $this->assertSame('disabled', $crawler->filterXPath('//input[@type="checkbox"]')->attr('disabled'));
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[subject]'] = 'Ton mot de passe';

        $client->submit($form);

        $this->assertTrue($this->settingOf('password-reset')->isEnabled());
    }

    public function testResetGoesBackToTheMailOfTheCode(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::EDIT)->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[enabled]']->untick();
        $form['automatic_mail_setting[subject]'] = 'Autre sujet';
        $client->submit($form);
        $crawler = $client->followRedirect();

        $client->submit($crawler->filterXPath('//form[contains(@action, "/retablir")]')->form());

        $this->assertTrue($client->getResponse()->isRedirect('/admin/mails/automatiques/pre-membership-invite'));
        $this->assertNull($this->settingOf('pre-membership-invite'));
    }

    public function testAMailDisabledByDefaultCannotBeEnabledWhileEmpty(): void
    {
        $client = $this->loginAs('admin');
        $crawler = $client->request('GET', '/admin/mails/automatiques/');
        $this->assertCount(1, $crawler->filterXPath('//tr[.//a[contains(@href, "/beneficiary-no-longer-new")]]//small[contains(., "désactivé")]'));
        $this->assertNull($crawler->filterXPath(self::NEW_SWITCH . '//input[@type="checkbox"]')->attr('checked'));

        $client->submit($crawler->filterXPath(self::NEW_SWITCH)->form());

        $this->assertStringContainsString('n\'a pas encore de sujet ou de contenu', $client->followRedirect()->text());
        $this->assertNull($this->settingOf('beneficiary-no-longer-new'));

        $form = $client->request('GET', self::NEW_EDIT)->selectButton('Enregistrer')->form();
        $this->assertSame('', trim((string) $form['automatic_mail_setting[body]']->getValue()));
        $form['automatic_mail_setting[enabled]']->tick();
        $crawler = $client->submit($form);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('Un mail sans sujet ne peut pas être envoyé', $crawler->text());
        $this->assertStringContainsString('Un mail sans contenu ne peut pas être envoyé', $crawler->text());
        $this->assertNull($this->settingOf('beneficiary-no-longer-new'));

        // a body without a subject is not enough
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[enabled]']->tick();
        $form['automatic_mail_setting[body]'] = '<p>Bravo !</p>';
        $crawler = $client->submit($form);

        $this->assertStringContainsString('Un mail sans sujet ne peut pas être envoyé', $crawler->text());
        $this->assertStringNotContainsString('Un mail sans contenu ne peut pas être envoyé', $crawler->text());
        $this->assertNull($this->settingOf('beneficiary-no-longer-new'));
    }

    public function testTheSwitchRefusesAMailDisabledByDefaultWithABodyButNoSubject(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::NEW_EDIT)->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[body]'] = '<p>Bravo !</p>';
        $client->submit($form);

        $client->submit($client->followRedirect()->filterXPath(self::NEW_SWITCH)->form());

        $this->assertStringContainsString('n\'a pas encore de sujet ou de contenu', $client->followRedirect()->text());
        $this->assertFalse($this->settingOf('beneficiary-no-longer-new')->isEnabled());
    }

    public function testAMailDisabledByDefaultIsWrittenEnabledThenReset(): void
    {
        $client = $this->loginAs('admin');
        $crawler = $client->request('GET', self::NEW_EDIT);
        $this->assertNull($crawler->filterXPath('//input[@type="checkbox"]')->attr('checked'));
        $form = $crawler->selectButton('Enregistrer')->form();
        $form['automatic_mail_setting[enabled]']->tick();
        $form['automatic_mail_setting[subject]'] = 'Bravo {{ beneficiary.firstname }}';
        $form['automatic_mail_setting[body]'] = '<p>Bravo {{ beneficiary.firstname }} !</p>';

        $client->submit($form);

        $setting = $this->settingOf('beneficiary-no-longer-new');
        $this->assertTrue($setting->isEnabled());
        $this->assertSame('<p>Bravo {{ beneficiary.firstname }} !</p>', $setting->getBody());

        // switched off: the text is kept
        $client->submit($client->followRedirect()->filterXPath(self::NEW_SWITCH)->form());
        $setting = $this->settingOf('beneficiary-no-longer-new');
        $this->assertFalse($setting->isEnabled());
        $this->assertNotNull($setting->getBody());

        // reset: empty and disabled again
        $client->submit($client->followRedirect()->filterXPath('//form[contains(@action, "/retablir")]')->form());
        $this->assertNull($this->settingOf('beneficiary-no-longer-new'));
        $this->assertStringContainsString('ce mail ne part plus', $client->followRedirect()->text());
    }

    public function testSavingAMailDisabledByDefaultAsItIsStoresNothing(): void
    {
        $client = $this->loginAs('admin');
        $form = $client->request('GET', self::NEW_EDIT)->selectButton('Enregistrer')->form();

        $client->submit($form);

        $this->assertTrue($client->getResponse()->isRedirect('/admin/mails/automatiques/beneficiary-no-longer-new'));
        $this->assertNull($this->settingOf('beneficiary-no-longer-new'));
    }

    private function settingOf(string $code): ?AutomaticMailSetting
    {
        $em = static::$container->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(AutomaticMailSetting::class)->findOneBy(['code' => $code]);
    }
}
