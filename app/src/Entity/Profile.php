<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProfileRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ProfileRepository::class)]
#[ORM\Table(name: 'profiles')]
#[ORM\HasLifecycleCallbacks]
class Profile
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[Groups('profile:read')]
    private ?Uuid $id = null;

    #[ORM\Column(length: 255)]
    #[Groups('profile:read')]
    private ?string $name = null;

    #[ORM\Column(length: 255)]
    #[Groups('profile:read')]
    private ?string $title = null;

    /**
     * @var list<string>
     */
    #[ORM\Column]
    #[Groups('profile:read')]
    private array $skills = [];

    #[ORM\Column(type: Types::SMALLINT)]
    #[Groups('profile:read')]
    private ?int $experienceYears = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups('profile:read')]
    private ?string $summary = null;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column]
    #[Groups('profile:read')]
    private array $preferences = [];

    #[ORM\Column]
    #[Groups('profile:read')]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[Groups('profile:read')]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getSkills(): array
    {
        return $this->skills;
    }

    /**
     * @param list<string> $skills
     */
    public function setSkills(array $skills): static
    {
        $this->skills = $skills;

        return $this;
    }

    public function getExperienceYears(): ?int
    {
        return $this->experienceYears;
    }

    public function setExperienceYears(int $experienceYears): static
    {
        $this->experienceYears = $experienceYears;

        return $this;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPreferences(): array
    {
        return $this->preferences;
    }

    /**
     * @param array<string, mixed> $preferences
     */
    public function setPreferences(array $preferences): static
    {
        $this->preferences = $preferences;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function updateTimestamps(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PrePersist]
    public function initializeTimestamps(): void
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }
}
