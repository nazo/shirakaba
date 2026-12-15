<?php

namespace App\Controller;

use App\Entity\Project;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class ProjectController extends AbstractController
{
    #[Route('/projects/{id}', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED')]
    #[IsGranted('view', subject: 'project', statusCode: 404)]
    public function show(Project $project): JsonResponse
    {
        return $this->json(['id' => $project->id, 'title' => $project->title]);
    }
}
