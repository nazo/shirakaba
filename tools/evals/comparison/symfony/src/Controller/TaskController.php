<?php

namespace App\Controller;

use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class TaskController extends AbstractController
{
    #[Route('/tasks/{id}', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED')]
    public function show(int $id, EntityManagerInterface $entityManager): JsonResponse
    {
        $task = $entityManager->getRepository(Task::class)->findOneBy(['id' => $id]) ?? throw $this->createNotFoundException();

        return $this->json(['id' => $task->id, 'title' => $task->title]);
    }

    #[Route('/tasks/{id}/complete', methods: ['POST'])]
    #[IsGranted('IS_AUTHENTICATED')]
    #[IsGranted('complete', subject: 'task')]
    public function complete(Task $task, EntityManagerInterface $entityManager): JsonResponse
    {
        $task->done = true;
        $entityManager->flush();

        return $this->json(['id' => $task->id, 'done' => true]);
    }
}
