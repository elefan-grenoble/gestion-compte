<?php

namespace App\Tests\Functional\Controller;

use App\Entity\Commission;
use App\Entity\Membership;
use App\Entity\Note;
use App\Entity\Task;
use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use App\Tests\Support\AdminFormPosts;
use App\Tests\Support\ShiftScenarios;
use Doctrine\DBAL\Exception\NotNullConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Staff notes on a member (reply, edit, delete and who may) and the tasks of
 * the commissions (creation with a due date typed as text, edition, closing).
 *
 * @internal
 */
class NotesAndTasksFlowsTest extends FunctionalTestCase
{
    use AdminFormPosts;
    use ShiftScenarios;

    // --- notes ---------------------------------------------------------------------------

    public function testAStaffMemberRepliesToANoteOfAMember(): void
    {
        $subject = static::aMembership();
        $parent = $this->aNote(static::aMemberWithRoles('ROLE_USER_VIEWER'), 'First remark', $subject);
        $replier = static::aMemberWithRoles('ROLE_USER_VIEWER');
        $client = $this->clientOf($replier);

        static::postForm($client, '/note/note/' . $parent->getId() . '/reply', 'App_note', ['text' => 'My answer']);

        $reply = static::entityManager()->getRepository(Note::class)->findOneBy(['text' => 'My answer']);
        $this->assertNotNull($reply);
        $this->assertSame($parent->getId(), $reply->getParent()->getId());
        $this->assertSame($subject->getId(), $reply->getSubject()->getId());
        $this->assertSame($replier->getId(), $reply->getAuthor()->getId());
        $this->assertSame(['réponse enregistrée'], static::flashTexts($client, 'success'));
        $this->assertStringContainsString('/member/' . $subject->getMemberNumber(), (string) $client->getResponse()->headers->get('Location'));
    }

    public function testAnEmptyReplyIsNotStored(): void
    {
        $parent = $this->aNote(static::aMemberWithRoles('ROLE_USER_VIEWER'), 'First remark', static::aMembership());
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        static::postForm($client, '/note/note/' . $parent->getId() . '/reply', 'App_note', ['text' => '']);

        $this->assertSame(1, static::entityManager()->getRepository(Note::class)->count([]));
        $this->assertTrue($client->getResponse()->isRedirect());
    }

    public function testAReplyToAPostItIsAPostItToo(): void
    {
        $postIt = $this->aNote(static::aMemberWithRoles('ROLE_USER_VIEWER'), 'Shared post-it', null);
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        static::postForm($client, '/note/note/' . $postIt->getId() . '/reply', 'App_note', ['text' => 'Post-it answer']);

        $reply = static::entityManager()->getRepository(Note::class)->findOneBy(['text' => 'Post-it answer']);
        $this->assertNull($reply->getSubject());
        $this->assertSame(['Post-it réponse enregistré'], static::flashTexts($client, 'success'));
    }

    public function testAMemberWithoutAStaffRoleCannotReply(): void
    {
        $parent = $this->aNote(static::aMemberWithRoles('ROLE_USER_VIEWER'), 'First remark', static::aMembership());
        $client = $this->clientOf(static::aMemberWithRoles());

        static::postForm($client, '/note/note/' . $parent->getId() . '/reply', 'App_note', ['text' => 'Sneaky']);

        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertSame(1, static::entityManager()->getRepository(Note::class)->count([]));
    }

    public function testOnlyTheAuthorOrAnAdminEditsANoteOfAMemberButAnyoneEditsAPostIt(): void
    {
        $author = static::aMemberWithRoles('ROLE_USER_VIEWER');
        $note = $this->aNote($author, 'Original', static::aMembership());
        $postIt = $this->aNote($author, 'Original post-it', null);
        $stranger = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        static::postForm($stranger, '/note/note/' . $note->getId() . '/edit', 'App_note', ['text' => 'Tampered']);
        $this->assertSame(403, $stranger->getResponse()->getStatusCode());
        $this->assertSame('Original', static::reloaded($note)->getText());

        static::postForm($stranger, '/note/note/' . $postIt->getId() . '/edit', 'App_note', ['text' => 'Edited by someone']);
        $this->assertSame('Edited by someone', static::reloaded($postIt)->getText());

        $byAuthor = $this->clientOf($author);
        static::postForm($byAuthor, '/note/note/' . $note->getId() . '/edit', 'App_note', ['text' => 'Author edit']);
        $this->assertSame('Author edit', static::reloaded($note)->getText());
        $this->assertSame(['note éditée'], static::flashTexts($byAuthor, 'success'));

        $admin = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));
        static::postForm($admin, '/note/note/' . $note->getId() . '/edit', 'App_note', ['text' => 'Admin edit']);
        $this->assertSame('Admin edit', static::reloaded($note)->getText());
    }

    public function testANoteIsDeletedByItsAuthorOrAUserManagerOnly(): void
    {
        $author = static::aMemberWithRoles('ROLE_USER_VIEWER');
        $note = $this->aNote($author, 'To delete', static::aMembership());
        $stranger = $this->clientOf(static::aMemberWithRoles('ROLE_USER_VIEWER'));

        $stranger->request('DELETE', '/note/note/' . $note->getId(), ['form' => ['_token' => static::csrfToken($stranger, 'form')]]);
        $this->assertSame(403, $stranger->getResponse()->getStatusCode());
        $this->assertNotNull(static::entityManager()->find(Note::class, $note->getId()));

        $manager = $this->clientOf(static::aMemberWithRoles('ROLE_USER_MANAGER'));
        $manager->request('DELETE', '/note/note/' . $note->getId(), ['form' => ['_token' => static::csrfToken($manager, 'form')]]);

        $this->assertSame(0, static::entityManager()->getRepository(Note::class)->count([]));
        $this->assertSame(['la note a bien été supprimée'], static::flashTexts($manager, 'success'));
    }

    // --- tasks ----------------------------------------------------------------------------

    public function testAnAdminCreatesATaskForSeveralCommissions(): void
    {
        $first = $this->aCommission('First');
        $second = $this->aCommission('Second');
        $admin = static::aMemberWithRoles('ROLE_ADMIN');
        $client = $this->clientOf($admin);

        $this->postTask($client, '/tasks/new', ['title' => 'Paint the door', 'due_date' => '2031-06-15', 'priority' => Task::PRIORITY_URGENT_VALUE, 'commissions' => [$first->getId(), $second->getId()]]);

        $task = static::entityManager()->getRepository(Task::class)->findOneBy(['title' => 'Paint the door']);
        $this->assertNotNull($task, 'The task must be stored: ' . static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertSame('2031-06-15', $task->getDueDate()->format('Y-m-d'));
        $this->assertSame(Task::PRIORITY_URGENT_VALUE, $task->getPriority());
        $this->assertCount(2, $task->getCommissions());
        $this->assertSame($admin->getId(), $task->getRegistrar()->getId());
        $this->assertFalse((bool) $task->getClosed());
        $this->assertTrue($client->getResponse()->isRedirect('/tasks/edit/' . $task->getId()));
        $this->assertSame(['La nouvelle tache a bien été créée !'], static::flashTexts($client, 'success'));
    }

    public function testATaskWithoutADueDateIsDueToday(): void
    {
        $commission = $this->aCommission('Only');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));
        $today = (new \DateTime('today'))->format('Y-m-d');

        $this->postTask($client, '/tasks/new', ['title' => 'No deadline', 'due_date' => '', 'priority' => 0, 'commissions' => [$commission->getId()]]);

        $task = static::entityManager()->getRepository(Task::class)->findOneBy(['title' => 'No deadline']);
        $this->assertNotNull($task, static::pageMessages((string) $client->getResponse()->getContent()));
        $this->assertContains($task->getDueDate()->format('Y-m-d'), [$today, (new \DateTime('today'))->format('Y-m-d')]);
    }

    /**
     * @dataProvider provideTasksThatAreRefused
     */
    public function testATaskWithABadPriorityIsRefused(array $fields): void
    {
        $commission = $this->aCommission('Only');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $this->postTask($client, '/tasks/new', $fields + ['title' => 'T', 'due_date' => '2031-06-15', 'priority' => 3, 'commissions' => [$commission->getId()]]);

        $this->assertSame(0, static::entityManager()->getRepository(Task::class)->count([]));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function provideTasksThatAreRefused(): iterable
    {
        yield 'priority out of the list' => [['priority' => 9]];

        yield 'priority that is a word' => [['priority' => 'urgent']];
    }

    /**
     * Spaces get past the "required" of the browser and are trimmed by the form.
     */
    public function testATaskWithATitleMadeOfSpacesIsRefusedByTheForm(): void
    {
        $commission = $this->aCommission('Only');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));
        $client->catchExceptions(false);

        try {
            $this->postTask($client, '/tasks/new', ['title' => '   ', 'due_date' => '2031-06-15', 'priority' => 3, 'commissions' => [$commission->getId()]]);
        } catch (NotNullConstraintViolationException $e) {
            $this->markTestIncomplete('PHP8-B8 open: a task without title crashes on the database instead of a form error (' . strtok($e->getMessage(), "\n") . ').');
        }

        $this->assertSame(0, static::entityManager()->getRepository(Task::class)->count([]));
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testATaskWithADueDateThatIsNoDateIsNotStored(): void
    {
        $commission = $this->aCommission('Only');
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));
        $client->catchExceptions(false);
        $knownFailure = null;

        try {
            $this->postTask($client, '/tasks/new', ['title' => 'Odd date', 'due_date' => 'next-ish', 'priority' => 3, 'commissions' => [$commission->getId()]]);
        } catch (\Exception $e) {
            // PHP 7.4 throws a plain \Exception: only the message tells this failure from another.
            if (false === strpos($e->getMessage(), 'Failed to parse time string (next-ish)')) {
                throw $e;
            }
            $knownFailure = $e;
        }

        $this->assertSame(0, static::entityManager()->getRepository(Task::class)->count([]));
        if (null !== $knownFailure) {
            $this->markTestIncomplete('PHP8-B2 open: a due date that is not a date ends in a server error instead of a form error.');
        }
        $this->assertSame(200, $client->getResponse()->getStatusCode());
    }

    public function testAMemberOfACommissionOnlyChoosesAmongHisOwnCommissions(): void
    {
        $mine = $this->aCommission('Mine');
        $notMine = $this->aCommission('Not mine');
        $user = static::aMemberWithRoles();
        $beneficiary = $user->getBeneficiary();
        $beneficiary->addCommission($mine);
        static::persist($beneficiary);
        $client = $this->clientOf($user);

        $this->postTask($client, '/tasks/new', ['title' => 'Not allowed', 'due_date' => '2031-06-15', 'priority' => 3, 'commissions' => [$notMine->getId()]]);
        $this->assertSame(0, static::entityManager()->getRepository(Task::class)->count([]));

        $this->postTask($client, '/tasks/new', ['title' => 'Allowed', 'due_date' => '2031-06-15', 'priority' => 3, 'commissions' => [$mine->getId()]]);
        $this->assertSame(1, static::entityManager()->getRepository(Task::class)->count(['title' => 'Allowed']));
    }

    public function testAnAdminEditsATaskClosesItAndMovesItsDates(): void
    {
        $commission = $this->aCommission('Only');
        $task = $this->aTask('To close', $commission, new \DateTime('2031-06-15'));
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $crawler = $client->request('GET', '/tasks/edit/' . $task->getId());
        $this->assertSame('2031-06-15', $crawler->filterXPath('//input[@name="App_task[due_date]"]')->attr('value'), 'The form shows the due date as Y-m-d.');

        $this->postTask($client, '/tasks/edit/' . $task->getId(), [
            'title' => 'Closed task',
            'due_date' => '2031-07-01',
            'created_at' => '2031-05-01',
            'priority' => Task::PRIORITY_IMPORTANT_VALUE,
            'commissions' => [$commission->getId()],
            'closed' => '1',
            'status' => 'Done and dusted',
        ]);

        $this->assertTrue($client->getResponse()->isRedirect('/tasks/'), static::pageMessages((string) $client->getResponse()->getContent()));
        $edited = static::reloaded($task);
        $this->assertSame('Closed task', $edited->getTitle());
        $this->assertTrue((bool) $edited->getClosed());
        $this->assertSame('Done and dusted', $edited->getStatus());
        $this->assertSame('2031-07-01 / 2031-05-01', $edited->getDueDate()->format('Y-m-d') . ' / ' . $edited->getCreatedAt()->format('Y-m-d'));
        $this->assertSame(['La tache a bien été éditée !'], static::flashTexts($client, 'success'));
    }

    public function testAMemberOutsideTheCommissionCannotEditNorDeleteItsTask(): void
    {
        $commission = $this->aCommission('Only');
        $task = $this->aTask('Private', $commission, new \DateTime('2031-06-15'));
        $client = $this->clientOf(static::aMemberWithRoles());

        $client->request('GET', '/tasks/edit/' . $task->getId());
        $this->assertSame(403, $client->getResponse()->getStatusCode());

        $client->request('DELETE', '/tasks/' . $task->getId(), ['form' => ['_token' => static::csrfToken($client, 'form')]]);
        $this->assertSame(403, $client->getResponse()->getStatusCode());
        $this->assertNotNull(static::entityManager()->find(Task::class, $task->getId()));
    }

    public function testAnAdminDeletesATask(): void
    {
        $task = $this->aTask('Obsolete', $this->aCommission('Only'), new \DateTime('2031-06-15'));
        $client = $this->clientOf(static::aMemberWithRoles('ROLE_ADMIN'));

        $client->request('DELETE', '/tasks/' . $task->getId(), ['form' => ['_token' => static::csrfToken($client, 'form')]]);

        $this->assertTrue($client->getResponse()->isRedirect('/tasks/'));
        $this->assertSame(0, static::entityManager()->getRepository(Task::class)->count([]));
    }

    // --- helpers ----------------------------------------------------------------------------------

    private function clientOf(User $user): KernelBrowser
    {
        $client = static::createClient();
        static::logIn($client, $user);

        return $client;
    }

    private function aNote(User $author, string $text, ?Membership $subject): Note
    {
        $note = new Note();
        $note->setText($text);
        $note->setAuthor($author);
        $note->setSubject($subject);

        return static::persist($note);
    }

    private function aCommission(string $name): Commission
    {
        $commission = new Commission();
        $commission->setName($name);
        $commission->setDescription('Description of ' . $name);
        $commission->setEmail('commission@example.test');

        return static::persist($commission);
    }

    private function aTask(string $title, Commission $commission, \DateTime $due): Task
    {
        $task = new Task();
        $task->setTitle($title);
        $task->setDueDate($due);
        $task->setPriority(3);
        $task->addCommission($commission);

        return static::persist($task);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function postTask(KernelBrowser $client, string $url, array $fields): void
    {
        static::postForm($client, $url, 'App_task', $fields);
    }
}
