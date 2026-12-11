<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Last run of the background sending of the mails (command app:mail:send-pending).
 *
 * One row at most. It lives in the database, not in the cache: with Docker the
 * command runs in the "cron" container and the page in the "php" one, which do
 * not share var/cache. See App\Mail\MailQueueStatus.
 *
 * @ORM\Table(name="mail_queue_run")
 *
 * @ORM\Entity
 */
class MailQueueRun
{
    /**
     * @var int
     *
     * @ORM\Column(name="id", type="integer")
     *
     * @ORM\Id
     */
    private $id;

    /**
     * Unix timestamp of the last run.
     *
     * @var int
     *
     * @ORM\Column(name="last_run", type="integer")
     */
    private $lastRun;

    /**
     * The row is written by MailQueueStatus::touch() (SQL); this constructor
     * only documents its content.
     */
    public function __construct(int $lastRun)
    {
        $this->id = 1;
        $this->lastRun = $lastRun;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLastRun(): ?int
    {
        return $this->lastRun;
    }
}
