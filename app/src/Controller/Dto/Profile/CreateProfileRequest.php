<?php

namespace App\Controller\Dto\Profile;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateProfileRequest
{
    /**
     * @param list<string>         $skills
     * @param array<string, mixed> $preferences
     */
    public function __construct(
        // обов'язкові: без дефолту
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $name,

        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $title,

        #[Assert\Count(min: 1)]
        #[Assert\All([new Assert\NotBlank(), new Assert\Type('string'), new Assert\Length(max: 100)])]
        public array $skills,

        #[Assert\Range(min: 0, max: 60)]
        public int $experienceYears,

        // опційні: з дефолтом, завжди в кінці списку
        #[Assert\Length(max: 5000)]
        public ?string $summary = null,

        public array $preferences = [],
    ) {
    }
}
