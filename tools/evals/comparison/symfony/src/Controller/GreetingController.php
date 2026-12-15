<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

final class GreetingController extends AbstractController
{
    #[Route('/greet', methods: ['GET'])]
    public function __invoke(#[MapQueryParameter(validationFailedStatusCode: 400)] string $name): JsonResponse
    {
        return $this->json(['message' => "Hello, $name!"]);
    }
}
