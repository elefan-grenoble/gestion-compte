<?php

namespace App\Tests\Functional\Controller;

use App\Entity\DynamicContent;
use App\Entity\EmailTemplate;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * The pages where the dynamic contents and the email templates are written
 * tell their author which part of a text cannot be used.
 *
 * @internal
 */
class EditableTextPagesTest extends FunctionalTestCase
{
    private const REFUSAL = 'Le filtre « json_encode » n\'est pas disponible dans ce texte.';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        static::loadFixtures(['period']);
    }

    public function testADynamicContentThatCannotBeUsedIsNotSaved(): void
    {
        $client = static::createAuthenticatedClient('admin');
        $content = $this->dynamicContent('SHIFT_REMINDER_EMAIL', 'Bonjour');

        $this->submit($client, '/content/' . $content->getId() . '/edit', 'App_dynamic_content[content]', '{{ beneficiary.firstname|json_encode }}');

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString(self::REFUSAL, $client->getCrawler()->text());
        $this->assertStringContainsString('{{ beneficiary.firstname|json_encode }}', $client->getCrawler()->text(), 'The author goes on from their text.');
        $this->assertSame('Bonjour', $this->savedContent('dynamic_content', $content->getId()));
    }

    public function testAUsualDynamicContentIsSaved(): void
    {
        $client = static::createAuthenticatedClient('admin');
        $content = $this->dynamicContent('SHIFT_REMINDER_EMAIL', 'Bonjour');

        $this->submit($client, '/content/' . $content->getId() . '/edit', 'App_dynamic_content[content]', 'Bonjour {{ beneficiary.firstname }}');

        $this->assertTrue($client->getResponse()->isRedirect('/content/'));
        $this->assertSame('Bonjour {{ beneficiary.firstname }}', $this->savedContent('dynamic_content', $content->getId()));
    }

    /**
     * The home page shows its contents as they are written.
     */
    public function testAContentThatIsNotWrittenInTwigTakesAnyText(): void
    {
        $client = static::createAuthenticatedClient('admin');
        $content = $this->dynamicContent('HOME_TOP', 'Bonjour');

        $this->submit($client, '/content/' . $content->getId() . '/edit', 'App_dynamic_content[content]', 'Écrivez {{ ici');

        $this->assertSame('Écrivez {{ ici', $this->savedContent('dynamic_content', $content->getId()));
    }

    public function testTheListOfTheContentsShowsTheOnesToCorrect(): void
    {
        $client = static::createAuthenticatedClient('admin');
        $this->dynamicContent('HOME_TOP', '{{ 1|json_encode }}');
        $this->dynamicContent('SHIFT_REMINDER_EMAIL', 'Bonjour {{ beneficiary.firstname }}');
        $this->assertSame([], $this->refusals($client, '/content/'));

        $this->dynamicContent('SHIFT_REMINDER_EMAIL', '{{ 1|json_encode }}');
        $refusals = $this->refusals($client, '/content/');

        $this->assertCount(1, $refusals);
        $this->assertStringContainsString(self::REFUSAL, $refusals[0]);
    }

    public function testAnEmailTemplateThatCannotBeUsedIsNotSaved(): void
    {
        $client = static::createAuthenticatedClient('admin');

        $this->submit($client, '/emailTemplate/new', 'App_email_template[content]', '{{template_content}}{{ 1|json_encode }}', ['App_email_template[name]' => 'Refused', 'App_email_template[description]' => 'Newsletter']);

        $this->assertSame(200, $client->getResponse()->getStatusCode());
        $this->assertStringContainsString(self::REFUSAL, $client->getCrawler()->text());
        $this->assertNull($this->emailTemplate('Refused'));
    }

    public function testAnEmailTemplateKeepsItsPreviousTextWhenTheNewOneCannotBeUsed(): void
    {
        $client = static::createAuthenticatedClient('admin');
        $this->submit($client, '/emailTemplate/new', 'App_email_template[content]', '<h1>{{ site_name }}</h1>{{template_content}}', ['App_email_template[name]' => 'Usual', 'App_email_template[description]' => 'Newsletter']);
        $this->assertTrue($client->getResponse()->isRedirect('/emailTemplate/'));
        $id = $this->emailTemplate('Usual')->getId();

        $this->submit($client, '/emailTemplate/' . $id . '/edit', 'App_email_template[content]', '{{ 1|json_encode }}');

        $this->assertStringContainsString(self::REFUSAL, $client->getCrawler()->text());
        $this->assertSame('<h1>{{ site_name }}</h1>{{template_content}}', $this->savedContent('email_template', $id));
    }

    public function testTheListOfTheEmailTemplatesShowsTheOnesToCorrect(): void
    {
        $client = static::createAuthenticatedClient('admin');
        $template = new EmailTemplate();
        $template->setName('To correct');
        $template->setDescription('');
        $template->setContent('{{template_content}}{{ 1|json_encode }}');
        $template->setCreatedBy(static::entityManager()->getRepository(User::class)->findOneBy(['username' => 'admin']));
        static::persist($template);

        $refusals = $this->refusals($client, '/emailTemplate/');

        $this->assertCount(1, $refusals);
        $this->assertStringContainsString(self::REFUSAL, $refusals[0]);
    }

    /**
     * @param array<string, string> $fields
     */
    private function submit(KernelBrowser $client, string $url, string $contentField, string $content, array $fields = []): void
    {
        $crawler = $client->request('GET', $url);
        $form = $crawler->filterXPath('//form[.//textarea[@name="' . $contentField . '"]]')->form($fields + [$contentField => $content]);
        $client->submit($form);
    }

    /**
     * @return string[]
     */
    private function refusals(KernelBrowser $client, string $url): array
    {
        return $client->request('GET', $url)->filterXPath('//*[@data-cy="refusal"]')->extract(['_text']);
    }

    private function dynamicContent(string $code, string $text): DynamicContent
    {
        $em = static::entityManager();
        $content = $em->getRepository(DynamicContent::class)->findOneBy(['code' => $code]);
        $content->setContent($text);
        $em->flush();

        return $content;
    }

    private function emailTemplate(string $name): ?EmailTemplate
    {
        return static::entityManager()->getRepository(EmailTemplate::class)->findOneBy(['name' => $name]);
    }

    private function savedContent(string $table, int $id): string
    {
        return static::entityManager()->getConnection()->fetchOne("SELECT content FROM {$table} WHERE id = ?", [$id]);
    }
}
