<?php

namespace App\Controller;

use App\Postcode\DatabaseNotReadyException;
use App\Postcode\PostcodeDatabase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PostcodeController
{
    private const MAX_LIMIT = 50;

    #[Route('/api/postcodes', name: 'api_postcodes', methods: ['GET'])]
    public function __invoke(Request $request, PostcodeDatabase $database): JsonResponse
    {
        $parameters = $request->query->all();
        $query = $parameters['q'] ?? '';
        $limit = filter_var($parameters['limit'] ?? 10, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_LIMIT]]);
        $all = filter_var($parameters['all'] ?? false, \FILTER_VALIDATE_BOOL, \FILTER_NULL_ON_FAILURE);

        if (!\is_string($query) || !mb_check_encoding($query, 'UTF-8')) {
            return $this->error('Der Parameter "q" muss ein Text in UTF-8 sein.', Response::HTTP_BAD_REQUEST);
        }
        if (false === $limit) {
            return $this->error(\sprintf('Der Parameter "limit" muss zwischen 1 und %d liegen.', self::MAX_LIMIT), Response::HTTP_BAD_REQUEST);
        }
        if (null === $all) {
            return $this->error('Der Parameter "all" muss 0 oder 1 sein.', Response::HTTP_BAD_REQUEST);
        }

        try {
            return $this->json($database->search($query, $limit, !$all));
        } catch (DatabaseNotReadyException $e) {
            return $this->error($e->getMessage(), Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }

    private function error(string $message, int $status): JsonResponse
    {
        return $this->json(['error' => $message], $status);
    }

    private function json(array $data, int $status = Response::HTTP_OK): JsonResponse
    {
        $response = new JsonResponse(status: $status);
        $response->setEncodingOptions($response->getEncodingOptions() | \JSON_UNESCAPED_UNICODE);

        return $response->setData($data);
    }
}
