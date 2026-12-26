<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * What the admin changed in an automatic mail (see App\Mail\AutomaticMailCatalog):
 * disabled, or another subject or body. No row: the mail is sent as written in
 * the code.
 *
 * @ORM\Table(name="automatic_mail_setting")
 *
 * @ORM\Entity
 */
class AutomaticMailSetting
{
    /**
     * @var int
     *
     * @ORM\Column(name="id", type="integer")
     *
     * @ORM\Id
     *
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    private $id;

    /**
     * Code of the mail in AutomaticMailCatalog.
     *
     * @var string
     *
     * @ORM\Column(name="code", type="string", length=64, unique=true)
     */
    private $code;

    /**
     * @var bool
     *
     * @ORM\Column(name="enabled", type="boolean", options={"default": 1})
     */
    private $enabled = true;

    /**
     * Twig template of the subject; null: the subject written in the code.
     *
     * @var null|string
     *
     * @ORM\Column(name="subject", type="string", length=255, nullable=true)
     */
    private $subject;

    /**
     * Twig template of the body (HTML); null: the template of the catalog.
     *
     * @var null|string
     *
     * @ORM\Column(name="body", type="text", nullable=true)
     */
    private $body;

    /**
     * @var null|\DateTime
     *
     * @ORM\Column(name="updated_at", type="datetime", nullable=true)
     */
    private $updatedAt;

    /**
     * @var null|User
     *
     * @ORM\ManyToOne(targetEntity="User")
     *
     * @ORM\JoinColumn(name="updated_by_id", referencedColumnName="id", onDelete="SET NULL")
     */
    private $updatedBy;

    public function __construct(string $code)
    {
        $this->code = $code;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): self
    {
        $this->subject = null === $subject || '' === trim($subject) ? null : $subject;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): self
    {
        $this->body = null === $body || '' === trim($body) ? null : $body;

        return $this;
    }

    /**
     * The subject or the body differs from the code.
     */
    public function isContentChanged(): bool
    {
        return null !== $this->subject || null !== $this->body;
    }

    public function getUpdatedAt(): ?\DateTime
    {
        return $this->updatedAt;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    public function touch(?User $by): self
    {
        $this->updatedAt = new \DateTime();
        $this->updatedBy = $by;

        return $this;
    }
}
