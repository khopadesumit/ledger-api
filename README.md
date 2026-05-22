# High-Load Core Ledger & Fund Transfer API

A production-ready, highly secure, and concurrent transactional fund transfer engine engineered using **Symfony 8.0**, **PHP 8.4**, **MySQL 8.4**, and **Redis**.

This component is explicitly built to preserve 100% financial data integrity, eliminate race conditions (double spending), and survive extreme request-flooding loads without degradation.

---

## Architectural & Technical Decisions

### 1. Money Representation & Precision Control
* **Decision:** All monetary tracking metrics use **Integers representing the minor currency units** (e.g., $100.00 is stored and calculated strictly as `10000` cents).
* **Reasoning:** Floating-point structures (`float`, `double`) are mathematically incapable of precise base-10 representations, introducing dangerous fractional rounding slippages over time. Storing absolute atomic minor values completely guarantees calculation accuracy.

### 2. High-Load Race Condition Protection (Anti-Double Spend)
* **Decision:** Applied strict **Database Pessimistic Locking (`SELECT ... FOR UPDATE`)** inside an isolated domain layer transaction scope.
* **Reasoning:** Optimistic locking can cause massive transaction drops under high load because of frequent version collisions. Pessimistic locking handles this efficiently by making concurrent execution threads wait.

### 3. Deadlock Elimination Engine
* **Decision:** Account keys are programmatically **sorted alphanumerically** before acquiring database row locks.
* **Reasoning:** If Thread 1 locks Account A then B, while Thread 2 concurrently locks Account B then A, the engine crashes into a database deadlock. Forcing a deterministic alphanumeric sort ensures all threads acquire rows in the exact same sequence, eliminating deadlocks entirely.

### 4. Write-Through Idempotency Shield
* **Decision:** Implemented an explicit header tracking check (`X-Idempotency-Key`) supported by an atomic Redis `SET NX` caching wrapper layer.
* **Reasoning:** Network interruptions cause client retries. If a transfer successfully passes database mutation routes but drops connectivity before responding, subsequent retries return the exact cached JSON payload response immediately without touching MySQL, preventing duplicate debits.

---

## System Requirements
* Docker & Docker Compose
* Git

---

## Installation & Setup Instructions

Run the following commands sequentially to initialize and run the infrastructure meshes locally:

### 1. Fire up the Container Network
```bash
docker compose -f docker-compose.yml up -d
```

### 2. Initialize the Development Database Schema
```bash
docker compose -f docker-compose.yml exec app php bin/console doctrine:schema:update --force
```

### 3. Initialize the Testing Environment Schema
```bash
docker compose -f docker-compose.yml exec -u root -e APP_ENV=test app sh -lc 'php bin/console doctrine:database:create --if-not-exists --env=test && php bin/console doctrine:schema:update --force --env=test'
```

## Execution Framework Verification (Testing)
The system includes comprehensive integration and functional test coverage verifying domain transaction boundaries, rollbacks, validation safety, and the Redis idempotency shield.

### Run Core Service Layer Integration Tests
```bash
docker compose -f docker-compose.yml exec -u root -e APP_ENV=test app php bin/phpunit tests/Service/TransferServiceTest.php
```

### Run HTTP REST API Controller Layer Tests
```bash
docker compose -f docker-compose.yml exec -u root -e APP_ENV=test app php bin/phpunit tests/Controller/TransferControllerTest.php
```

## Time Spent

Approximate time spent building this repository and tests: ~3 hours

## AI Tools and Prompts Used

- Assistant: GitHub Copilot (GPT-5 mini) driven via VS Code Copilot Chat to generate code, tests, and Docker configuration.
- Prompts included stepwise requests to scaffold Docker, create entities, services, controllers, tests, and debugging commands executed inside WSL.

If you need a detailed prompt log included in the repository, I can add it on request.
