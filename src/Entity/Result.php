<?php

namespace App\Entity;

use App\Repository\ResultRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ResultRepository::class), ORM\Table(name: 'results')]
class Result
{
    public final const string RESULT_ATTR = 'result';
    public final const string TIME_ATTR = 'time';
    public final const string USER_ATTR = 'user_id';
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private ?int $result = null;

    #[ORM\Column]
    private ?\DateTime $time = null;

    #[ORM\ManyToOne(inversedBy: 'results')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $user = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getResult(): ?int
    {
        return $this->result;
    }

    public function setResult(int $result): static
    {
        $this->result = $result;

        return $this;
    }

    public function getTime(): ?\DateTime
    {
        return $this->time;
    }

    public function setTime(\DateTime $time): static
    {
        $this->time = $time;

        return $this;
    }

    public function getUserId() : ?int
    {
        return ($this->user == null) ? null : $this->user->getId();
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }
}
