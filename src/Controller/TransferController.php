<?php

namespace App\Controller;

use App\DTO\TransferRequestDto;
use App\Service\IdempotencyService;
use App\Service\TransferService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use InvalidArgumentException;
use Exception;

#[Route('/api/v1')]
class TransferController extends AbstractController
{
    public function __construct(
        private IdempotencyService $idempotencyService,
        private TransferService $transferService,
        private ValidatorInterface $validator
        , private LoggerInterface $logger
    ) {}

    #[Route('/transfers', name: 'api_execute_transfer', methods: ['POST'])]
    public function transfer(Request $request): JsonResponse {
        $idempotencyKey = $request->headers->get('X-Idempotency-Key');

        if (!$idempotencyKey) {
            return new JsonResponse([
                'status' => 'error',
                'message' => 'Missing mandatory X-Idempotency-Key header.'
            ], Response::HTTP_BAD_REQUEST);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse([
                'status' => 'error',
                'message' => 'Invalid JSON payload.'
            ], Response::HTTP_BAD_REQUEST);
        }

        $dto = new TransferRequestDto(
            $data['sourceAccountId'] ?? '',
            $data['targetAccountId'] ?? '',
            isset($data['amount']) ? (int) $data['amount'] : 0,
            $data['currency'] ?? ''
        );

        $violations = $this->validator->validate($dto);
        if (count($violations) > 0) {
            $messages = [];
            foreach ($violations as $violation) {
                $messages[] = $violation->getMessage();
            }

            return new JsonResponse([
                'status' => 'error',
                'errors' => $messages,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!$this->idempotencyService->lockRequest($idempotencyKey)) {
            if ($this->idempotencyService->isPending($idempotencyKey)) {
                $this->logger->info('Idempotency collision: request already pending.', ['key' => $idempotencyKey]);
                return new JsonResponse([
                    'status' => 'error',
                    'message' => 'A matching request is already processing. Please wait.'
                ], Response::HTTP_CONFLICT);
            }

            $cachedResponse = $this->idempotencyService->getCachedResponse($idempotencyKey);
            if ($cachedResponse) {
                $this->logger->info('Idempotency hit: returning cached response.', ['key' => $idempotencyKey]);
                return new JsonResponse($cachedResponse, Response::HTTP_OK);
            }
        }

        try {
            $this->logger->info('Initiating transfer execution path.', [
                'source' => $dto->sourceAccountId,
                'target' => $dto->targetAccountId,
                'amount' => $dto->amount,
                'currency' => $dto->currency,
                'key' => $idempotencyKey
            ]);
            $ledgerEntry = $this->transferService->executeTransfer(
                $dto->sourceAccountId,
                $dto->targetAccountId,
                $dto->amount,
                $dto->currency
            );

            $successPayload = [
                'status' => 'success',
                'data' => [
                    'transaction_id' => $ledgerEntry->getId(),
                    'source_account_id' => $ledgerEntry->getSourceAccountId(),
                    'target_account_id' => $ledgerEntry->getTargetAccountId(),
                    'amount' => $ledgerEntry->getAmount(),
                    'currency' => $ledgerEntry->getCurrency(),
                    'created_at' => $ledgerEntry->getCreatedAt()->format(\DateTimeInterface::ATOM)
                ]
            ];

            $this->idempotencyService->saveResponse($idempotencyKey, $successPayload);

            $this->logger->info('Transfer completed successfully.', [
                'transaction_id' => $ledgerEntry->getId(),
                'key' => $idempotencyKey
            ]);

            return new JsonResponse($successPayload, Response::HTTP_CREATED);

        } catch (InvalidArgumentException $e) {
            $this->idempotencyService->removeLock($idempotencyKey);
            $this->logger->warning('Transfer validation failure.', [
                'message' => $e->getMessage(),
                'source' => $dto->sourceAccountId,
                'target' => $dto->targetAccountId,
                'key' => $idempotencyKey
            ]);
            return new JsonResponse([
                'status' => 'error',
                'message' => $e->getMessage()
            ], Response::HTTP_UNPROCESSABLE_ENTITY);

        } catch (Exception $e) {
            $this->idempotencyService->removeLock($idempotencyKey);
            $this->logger->critical('System anomaly during transfer execution.', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'key' => $idempotencyKey
            ]);
            return new JsonResponse([
                'status' => 'error',
                'message' => 'An internal infrastructure anomaly occurred.'
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
