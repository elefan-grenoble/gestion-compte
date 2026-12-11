<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Setting;
use App\Entity\User;
use App\Service\SettingsManager;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\Builder\BeneficiaryBuilder;
use App\Tests\Support\Builder\MembershipBuilder;
use App\Tests\Support\Builder\UserBuilder;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Form;

/**
 * The application settings saved in the database (setting table) and their
 * form, /superadmin/settings.
 *
 * @internal
 */
class SuperAdminSettingsControllerTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // no saved setting: every test starts from the defaults
        $em = static::entityManager();
        foreach ($em->getRepository(Setting::class)->findAll() as $setting) {
            $em->remove($setting);
        }
        $em->flush();
        static::$container->get('cache.app')->delete('settings.all');
    }

    public function testTheFormShowsTheValuesInUseBeforeAnythingIsSaved(): void
    {
        $client = static::createClient();
        static::logIn($client, $this->aUserWithRoles('ROLE_SUPER_ADMIN'));

        $form = $this->settingsForm($client);

        $this->assertSame('#51CAE9', $form['settings[main_color]']->getValue());
        $this->assertTrue($form['settings[display_gauge]']->hasValue(), 'The gauge is displayed by default.');
    }

    public function testASuperAdminSavesTheSettings(): void
    {
        $client = static::createClient();
        static::logIn($client, $this->aUserWithRoles('ROLE_SUPER_ADMIN'));
        $form = $this->settingsForm($client);
        $form['settings[main_color]'] = '#123456';
        $form['settings[display_gauge]']->untick();

        $client->submit($form);

        $this->assertTrue($client->getResponse()->isRedirect('/superadmin/settings'));
        $settings = static::$container->get(SettingsManager::class);
        $this->assertSame('#123456', $settings->get('main_color'));
        $this->assertFalse($settings->get('display_gauge'));

        $client->request('GET', '/');
        $this->assertStringContainsString('background-color: #123456', $client->getResponse()->getContent());
    }

    public function testAColourThatIsNotRrggbbIsRefused(): void
    {
        $client = static::createClient();
        static::logIn($client, $this->aUserWithRoles('ROLE_SUPER_ADMIN'));
        $form = $this->settingsForm($client);
        $form['settings[main_color]'] = 'red; } body { display: none';

        $crawler = $client->submit($form);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString('La couleur doit être au format #RRGGBB.', $crawler->text());
        $this->assertSame([], static::$container->get(SettingsManager::class)->all());
    }

    public function testAnAdminCannotChangeTheSettings(): void
    {
        $client = static::createClient();
        static::logIn($client, $this->aUserWithRoles('ROLE_ADMIN'));

        $client->request('GET', '/superadmin/settings');

        $this->assertSame(403, $client->getResponse()->getStatusCode());
    }

    public function testADefaultIsUsedForASettingNeverSaved(): void
    {
        $settings = static::$container->get(SettingsManager::class);

        $this->assertTrue($settings->get('display_gauge'));
        $this->assertSame('fallback', $settings->get('unknown', 'fallback'));
        $this->assertNull($settings->get('unknown'));
    }

    private function settingsForm(KernelBrowser $client): Form
    {
        $crawler = $client->request('GET', '/superadmin/settings');
        $this->assertSame(200, $client->getResponse()->getStatusCode());

        return $crawler->filterXPath("//form[@name='settings']//button[@type='submit']")->form();
    }

    private function aUserWithRoles(string ...$roles): User
    {
        return static::persist(
            MembershipBuilder::aMembership()
                ->withMainBeneficiary(BeneficiaryBuilder::aBeneficiary()->withUser(UserBuilder::aUser()->withRoles(...$roles)))
                ->build()
        )->getMainBeneficiary()->getUser();
    }
}
