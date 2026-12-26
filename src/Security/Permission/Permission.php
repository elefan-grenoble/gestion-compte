<?php

namespace App\Security\Permission;

/**
 * One permission of the catalog: what a member may do, given by the formations.
 */
final class Permission
{
    private string $code;
    private string $category;
    private string $label;
    private string $description;
    private ?string $parent;
    private ?string $view;

    /**
     * @param null|string $parent the permission this one refines (a part of a member's file, of the member's file)
     * @param null|string $view   the read permission included in this write permission
     */
    public function __construct(string $code, string $category, string $label, string $description, ?string $parent = null, ?string $view = null)
    {
        $this->code = $code;
        $this->category = $category;
        $this->label = $label;
        $this->description = $description;
        $this->parent = $parent;
        $this->view = $view;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getParent(): ?string
    {
        return $this->parent;
    }

    public function getView(): ?string
    {
        return $this->view;
    }
}
