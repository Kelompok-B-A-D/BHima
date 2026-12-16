<?php

namespace Tests\Unit;

use App\Services\Quota\LlmErrorRecord;
use Error;
use PHPUnit\Framework\TestCase;

class LlmErrorRecordTest extends TestCase
{
    public function test_defaults_and_token_normalization(): void
    {
        $defaultRecord = new LlmErrorRecord(
            source: 'consultation',
            provider: 'api',
            errorCode: 'timeout',
        );

        $this->assertSame('consultation', $defaultRecord->source);
        $this->assertSame('api', $defaultRecord->provider);
        $this->assertSame('timeout', $defaultRecord->errorCode);
        $this->assertNull($defaultRecord->sessionUuid);
        $this->assertTrue($defaultRecord->affectsCircuit);
        $this->assertSame(0, $defaultRecord->promptTokens);
        $this->assertSame(0, $defaultRecord->completionTokens);
        $this->assertSame(0, $defaultRecord->totalTokens);

        $derivedTotalRecord = new LlmErrorRecord(
            source: 'analysis',
            provider: 'deepseek',
            errorCode: 'invalid_json',
            sessionUuid: 'sess-123',
            affectsCircuit: false,
            promptTokens: -15,
            completionTokens: 42,
            totalTokens: 0,
        );

        $this->assertFalse($derivedTotalRecord->affectsCircuit);
        $this->assertSame(0, $derivedTotalRecord->promptTokens);
        $this->assertSame(42, $derivedTotalRecord->completionTokens);
        $this->assertSame(42, $derivedTotalRecord->totalTokens);

        $explicitTotalRecord = new LlmErrorRecord(
            source: 'analysis',
            provider: 'deepseek',
            errorCode: 'invalid_json',
            promptTokens: 30,
            completionTokens: 20,
            totalTokens: 99,
        );

        $this->assertSame(99, $explicitTotalRecord->totalTokens);
    }

    public function test_properties_are_readonly(): void
    {
        $record = new LlmErrorRecord(
            source: 'consultation',
            provider: 'api',
            errorCode: 'http_error',
        );

        $this->expectException(Error::class);
        $record->errorCode = 'mutated';
    }
}
