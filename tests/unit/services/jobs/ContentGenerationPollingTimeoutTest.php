<?php

namespace ContAI\Tests\Unit\Services\Jobs;

use ContaiContentGenerationPollingJob;
use ContaiContentGeneratorService;
use ContaiKeyword;
use ContaiKeywordRepository;
use Mockery;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use WP_Mock;

require_once __DIR__ . '/../../../../includes/services/jobs/ContentGenerationPollingJob.php';

/** #267: an old job is never marked failed without asking the API first. */
class ContentGenerationPollingTimeoutTest extends TestCase {

    private \ContaiJob $queued;

    public function setUp(): void {
        parent::setUp();
        WP_Mock::setUp();
        WP_Mock::userFunction('current_time')->andReturn('2026-01-01 00:00:00');
    }

    public function tearDown(): void {
        WP_Mock::tearDown();
        Mockery::close();
        parent::tearDown();
    }

    private function job(array $status, ContaiKeyword $keyword, ?string $expectedStatus): ContaiContentGenerationPollingJob {
        $content = Mockery::mock(ContaiContentGeneratorService::class);
        $content->shouldReceive('getRemoteJobStatus')->once()->andReturn($status);

        $keywords = Mockery::mock(ContaiKeywordRepository::class);
        $keywords->shouldReceive('findById')->andReturn($keyword);
        if ($expectedStatus !== null) {
            $keywords->shouldReceive('update')->once();
        }

        $reflection = new ReflectionClass(ContaiContentGenerationPollingJob::class);
        $job = $reflection->newInstanceWithoutConstructor();
        foreach (['content_service' => $content, 'keyword_repository' => $keywords] as $name => $value) {
            $property = $reflection->getProperty($name);
            $property->setAccessible(true);
            $property->setValue($job, $value);
        }

        $jobs = Mockery::mock(\ContaiJobRepository::class);
        $this->queued = \ContaiJob::create('content_generation_polling', [], 0);
        $jobs->shouldReceive('findById')->andReturn($this->queued);
        $jobs->shouldReceive('update');
        $property = $reflection->getProperty('job_repository');
        $property->setAccessible(true);
        $property->setValue($job, $jobs);

        return $job;
    }

    private function payload(int $age): array {
        return ['remote_job_id' => 'r1', 'keyword_id' => 7, 'job_id' => 3, 'poll_start_time' => time() - $age];
    }

    private function keyword(): ContaiKeyword {
        return new ContaiKeyword(['id' => 7, 'keyword' => 'x', 'status' => ContaiKeyword::STATUS_PROCESSING]);
    }

    public function test_an_overdue_job_still_running_is_kept(): void {
        $keyword = $this->keyword();
        $job = $this->job(['success' => true, 'status' => 'processing'], $keyword, null);

        $this->assertSame(['continue' => true], $job->handle($this->payload(3600)));
        $this->assertSame(ContaiKeyword::STATUS_PROCESSING, $keyword->getStatus());
    }

    public function test_an_overdue_job_that_cannot_be_reached_is_kept(): void {
        $keyword = $this->keyword();
        $job = $this->job(['success' => false, 'message' => 'down'], $keyword, null);

        $this->assertSame(['continue' => true], $job->handle($this->payload(3600)));
    }

    public function test_an_overdue_job_yields_its_place_to_new_articles(): void {
        $job = $this->job(['success' => false, 'message' => 'Job not found'], $this->keyword(), null);

        $job->handle($this->payload(3600));

        $this->assertLessThan(0, $this->queued->getPriority());
    }

    public function test_an_overdue_job_the_api_reports_as_failed_is_failed_with_its_refund(): void {
        $keyword = $this->keyword();
        $job = $this->job(
            ['success' => true, 'status' => 'failed', 'error' => 'boom'],
            $keyword,
            ContaiKeyword::STATUS_FAILED
        );

        $result = $job->handle($this->payload(3600));

        $this->assertSame('boom', $result['error']);
    }

    public function test_a_job_unfinished_after_a_day_is_given_up(): void {
        $keyword = $this->keyword();
        $job = $this->job(['success' => true, 'status' => 'pending'], $keyword, ContaiKeyword::STATUS_FAILED);

        $job->handle($this->payload(90000));

        $this->assertSame(ContaiKeyword::STATUS_FAILED, $keyword->getStatus());
    }

    public function test_an_overdue_job_the_api_completed_still_becomes_a_post(): void {
        WP_Mock::userFunction('do_action');
        $keyword = $this->keyword();
        $job = $this->job(
            ['success' => true, 'status' => 'completed', 'result' => ['title' => 't', 'content' => '<p>c</p>']],
            $keyword,
            null
        );
        $reflection = new ReflectionClass(ContaiContentGenerationPollingJob::class);
        $orchestrator = Mockery::mock(\ContaiPostGenerationOrchestrator::class);
        $orchestrator->shouldReceive('createPostFromApiResult')->once()
            ->andReturn(new \ContaiPostGenerationResult(42, 'https://example.com/p', null));
        $property = $reflection->getProperty('orchestrator');
        $property->setAccessible(true);
        $property->setValue($job, $orchestrator);
        $keywords = $reflection->getProperty('keyword_repository');
        $keywords->setAccessible(true);
        $keywords->getValue($job)->shouldReceive('update');

        $result = $job->handle($this->payload(3600));

        $this->assertSame(42, $result['post_id']);
        $this->assertSame(ContaiKeyword::STATUS_DONE, $keyword->getStatus());
    }
}
