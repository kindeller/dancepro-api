<?php

namespace App\Features\Operations\Services\GuardDuty;

use Aws\Sqs\SqsClient;
use Throwable;

final class ScanQueue
{
    private readonly SqsClient $client;

    public function __construct(private readonly ScanPlan $plan, private readonly ScanResults $results, ?SqsClient $client = null)
    {
        $this->client = $client ?? new SqsClient(['region' => $plan->region, 'version' => 'latest']);
    }

    public function assertAvailable(): void
    {
        $this->client->getQueueAttributes(['QueueUrl' => $this->plan->queue, 'AttributeNames' => ['QueueArn']]);
    }

    public function receive(): void
    {
        $batch = $this->client->receiveMessage([
            'QueueUrl' => $this->plan->queue, 'MaxNumberOfMessages' => 10, 'WaitTimeSeconds' => 20,
        ]);
        foreach ($batch['Messages'] ?? [] as $message) {
            try {
                $this->results->record($message['Body']);
                $this->client->deleteMessage(['QueueUrl' => $this->plan->queue, 'ReceiptHandle' => $message['ReceiptHandle']]);
            } catch (Throwable $error) {
                // Leave unacknowledged messages for SQS redelivery and the dead-letter queue.
                report($error);
            }
        }
    }
}
