<?php

namespace App\Controller\Dto\Profile;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateProfileRequest
{
    /**
     * @param list<string>|null         $skills
     * @param array<string, mixed>|null $preferences
     */
    public function __construct(
        #[Assert\Length(min: 1, max: 255)]
        public ?string $name = null,

        #[Assert\Length(min: 1, max: 255)]
        public ?string $title = null,

        #[Assert\Count(min: 1)]
        #[Assert\All([new Assert\NotBlank(), new Assert\Type('string')])]
        public ?array $skills = null,

        #[Assert\Range(min: 0, max: 60)]
        public ?int $experienceYears = null,

        #[Assert\Length(max: 5000)]
        public ?string $summary = null,

        public ?array $preferences = null,
    ) {
    }
}
