<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class TransferControllerTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $this->entityManager->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS=0;');
        $this->entityManager->getConnection()->executeStatement('TRUNCATE TABLE ledger_transactions;');
        $this->entityManager->getConnection()->executeStatement('TRUNCATE TABLE accounts;');
        $this->entityManager->getConnection()->executeStatement('SET FOREIGN_KEY_CHECKS=1;');

        // Clean idempotency keys to avoid stale-cache affecting tests
        try {
            if (method_exists(static::class, 'getContainer')) {
                $idempotency = self::getContainer()->get(\App\Service\IdempotencyService::class);
                $idempotency->removeLock('unique-transfer-key-12345');
                $idempotency->removeLock('test-error-key');
            }
        } catch (\Throwable $e) {
            // ignore failures — tests can still run without Redis
        }

        $accountA = new Account('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', 'USD', 20000);
        $accountB = new Account('c1a0e5b2-132d-434a-9ef8-8742b7a97712', 'USD', 5000);
        
        $this->entityManager->persist($accountA);
        $this->entityManager->persist($accountB);
        $this->entityManager->flush();
    }

    public function testSuccessfulTransferAndIdempotencyShield(): void
    {
        $idempotencyKey = 'unique-transfer-key-12345';
        $payload = [
            'sourceAccountId' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
            'targetAccountId' => 'c1a0e5b2-132d-434a-9ef8-8742b7a97712',
            'amount' => 5000,
            'currency' => 'USD'
        ];

        $this->client->request(
            'POST',
            '/api/v1/transfers',
            [],
            [],
            ['HTTP_X-Idempotency-Key' => $idempotencyKey, 'CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        $response = $this->client->getResponse();
        $this->assertEquals(Response::HTTP_CREATED, $response->getStatusCode());
        
        $data = json_decode($response->getContent(), true);
        $this->assertEquals('success', $data['status']);
        $this->assertEquals(5000, $data['data']['amount']);

        $this->client->request(
            'POST',
            '/api/v1/transfers',
            [],
            [],
            ['HTTP_X-Idempotency-Key' => $idempotencyKey, 'CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        $dupResponse = $this->client->getResponse();
        $this->assertEquals(Response::HTTP_OK, $dupResponse->getStatusCode(), 'Idempotent response should return 200 OK');
        
        $dupData = json_decode($dupResponse->getContent(), true);
        $this->assertEquals($data['data']['transaction_id'], $dupData['data']['transaction_id'], 'Transaction IDs must match exactly');
    }

    public function testMissingIdempotencyHeaderReturnsBadRequest(): void
    {
        $payload = [
            'sourceAccountId' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
            'targetAccountId' => 'c1a0e5b2-132d-434a-9ef8-8742b7a97712',
            'amount' => 1000,
            'currency' => 'USD'
        ];

        $this->client->request(
            'POST',
            '/api/v1/transfers',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        $this->assertEquals(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
    }

    public function testInvalidDtoInputTriggersValidationError(): void
    {
        $payload = [
            'sourceAccountId' => 'broken-uuid',
            'targetAccountId' => 'c1a0e5b2-132d-434a-9ef8-8742b7a97712',
            'amount' => -500,
            'currency' => 'INVALID_CURRENCY'
        ];

        $this->client->request(
            'POST',
            '/api/v1/transfers',
            [],
            [],
            ['HTTP_X-Idempotency-Key' => 'test-error-key', 'CONTENT_TYPE' => 'application/json'],
            json_encode($payload)
        );

        $this->assertEquals(Response::HTTP_UNPROCESSABLE_ENTITY, $this->client->getResponse()->getStatusCode());
    }
}
