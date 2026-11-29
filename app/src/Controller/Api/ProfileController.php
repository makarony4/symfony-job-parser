<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Controller\Dto\Profile\CreateProfileRequest;
use App\Controller\Dto\Profile\UpdateProfileRequest;
use App\Entity\Profile;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/profiles', name: 'api_profiles_')]
final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager, )
    {
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(
        #[MapRequestPayload] CreateProfileRequest $request,
    ): JsonResponse {
        $profile = new Profile()
            ->setName($request->name)
            ->setExperienceYears($request->experienceYears)
            ->setSummary($request->summary)
            ->setTitle($request->title)
            ->setSkills($request->skills)
            ->setPreferences($request->preferences);

        $this->entityManager->persist($profile);
        $this->entityManager->flush();

        return $this->json($profile, 201, ['Location' => $this->generateUrl('api_profiles_show'), ['id' => $profile->getId()]], ['groups' => 'profile:read']);
    }

    #[Route('/{id}', name: 'update', methods: ['PATCH'])]
    public function update(
        Profile $profile,
        #[MapRequestPayload] UpdateProfileRequest $updateProfileRequest,
    ): JsonResponse {
        $profile
            ->setName($updateProfileRequest->name ?? $profile->getName())
            ->setExperienceYears($updateProfileRequest->experienceYears ?? $profile->getExperienceYears())
            ->setSummary($updateProfileRequest->summary ?? $profile->getSummary())
            ->setTitle($updateProfileRequest->title ?? $profile->getTitle())
            ->setPreferences($updateProfileRequest->preferences ?? $profile->getPreferences())
            ->setSkills($updateProfileRequest->skills ?? $profile->getSkills());

        $this->entityManager->flush();

        return $this->json($profile, 201, ['Location' => '/api/profiles/'.$profile->getId()], ['groups' => 'profile:read']);
    }

    #[Route('/{id}', name: 'remove', methods: ['DELETE'])]
    public function remove(
        Profile $profile,
    ): JsonResponse {
        $this->entityManager->remove($profile);
        $this->entityManager->flush();

        return $this->json([], Response::HTTP_NO_CONTENT);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(
        Profile $profile,
    ): JsonResponse {
        return $this->json($profile, Response::HTTP_OK, [], ['groups' => 'profile:read']);
    }
}
