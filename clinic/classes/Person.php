<?php
declare(strict_types=1); 

abstract class Person
{
    protected ?int $id = null;
    protected string $firstName = '';
    protected string $lastName = '';
    protected ?string $contactNo = null;

    public function __construct(
        string $firstName = '',
        string $lastName = '',
        ?string $contactNo = null,
        ?int $id = null
    ) {
        $this->id = $id;
        $this->setFirstName($firstName);
        $this->setLastName($lastName);
        $this->setContactNo($contactNo);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): void
    {
        $this->id = $id;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): void
    {
        $this->firstName = InputValidator::name($firstName, 'First name');
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): void
    {
        $this->lastName = InputValidator::name($lastName, 'Last name');
    }

    public function getContactNo(): ?string
    {
        return $this->contactNo;
    }

    public function setContactNo(?string $contactNo): void
    {
        $this->contactNo = InputValidator::phone($contactNo);
    }

    public function getFullName(): string
    {
        return trim($this->firstName . ' ' . $this->lastName);
    }

    public function getInitials(): string
    {
        $f = mb_substr($this->firstName, 0, 1);
        $l = mb_substr($this->lastName, 0, 1);
        return mb_strtoupper($f . $l);
    }

    /**
     * Polymorphic display label overridden by Patient and Doctor.
     */
    abstract public function getDisplayLabel(): string;
}
