<?php

namespace App\Mail;

/**
 * Description of a mail the application sends by itself (see AutomaticMailCatalog),
 * shown in the admin: what it is for, when it leaves, to whom, and its content.
 *
 * The code that sends it is elsewhere (see getSentBy()); it goes through
 * AutomaticMailer, which applies the settings of the admin (disabled, other
 * subject or body).
 */
final class AutomaticMail
{
    public const SENDER_MEMBER = 'member';
    public const SENDER_SHIFT = 'shift';
    public const SENDER_TRANSACTIONAL = 'transactional';

    /** @var string */
    private $code;

    /** @var string */
    private $label;

    /** @var string */
    private $category;

    /** @var string */
    private $when;

    /** @var string */
    private $recipient;

    /** @var string */
    private $sender;

    /** @var string */
    private $subject;

    /** @var string */
    private $template;

    /** @var array<string, string> */
    private $variables;

    /** @var null|string */
    private $dynamicContent;

    /** @var string */
    private $sentBy;

    /** @var bool */
    private $mandatory;

    /** @var bool */
    private $enabledByDefault;

    /**
     * @param string                $code             stable identifier, used in the URL of the admin
     * @param string                $when             when the mail leaves, in a sentence
     * @param string                $sender           one of the SENDER_* constants
     * @param string                $subject          the subject, with its variable parts between « »
     * @param string                $template         Twig template of the body, under templates/
     * @param array<string, string> $variables        variables given to the template: name => meaning
     * @param null|string           $dynamicContent   code of the editable text (Contenus) shown in the mail, if any
     * @param string                $sentBy           class and method that send it
     * @param bool                  $mandatory        the admin cannot disable it (a member would be stuck without it)
     * @param bool                  $enabledByDefault false: the mail leaves only once enabled in the admin
     */
    public function __construct(
        string $code,
        string $label,
        string $category,
        string $when,
        string $recipient,
        string $sender,
        string $subject,
        string $template,
        array $variables,
        ?string $dynamicContent,
        string $sentBy,
        bool $mandatory = false,
        bool $enabledByDefault = true
    ) {
        $this->code = $code;
        $this->label = $label;
        $this->category = $category;
        $this->when = $when;
        $this->recipient = $recipient;
        $this->sender = $sender;
        $this->subject = $subject;
        $this->template = $template;
        $this->variables = $variables;
        $this->dynamicContent = $dynamicContent;
        $this->sentBy = $sentBy;
        $this->mandatory = $mandatory;
        $this->enabledByDefault = $enabledByDefault;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getWhen(): string
    {
        return $this->when;
    }

    public function getRecipient(): string
    {
        return $this->recipient;
    }

    public function getSender(): string
    {
        return $this->sender;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }

    /**
     * @return array<string, string>
     */
    public function getVariables(): array
    {
        return $this->variables;
    }

    public function getDynamicContent(): ?string
    {
        return $this->dynamicContent;
    }

    public function getSentBy(): string
    {
        return $this->sentBy;
    }

    public function isMandatory(): bool
    {
        return $this->mandatory;
    }

    /**
     * Sent when the admin changed nothing. A mail disabled by default (an empty
     * one, for instance) waits for the admin to write it and enable it.
     */
    public function isEnabledByDefault(): bool
    {
        return $this->mandatory || $this->enabledByDefault;
    }
}
