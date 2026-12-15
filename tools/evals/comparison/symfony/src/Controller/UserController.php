<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class UserController extends AbstractController
{
    #[Route('/users/1', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED')]
    public function show(#[MapQueryParameter] string $fields = ''): JsonResponse
    {
        $user = ['id' => 1, 'name' => 'Ada'];
        if ($fields === 'nickname') {
            $user['nickname'] = 'A';
        }

        return $this->json($user);
    }
}
