<?php

namespace App\Services\Quota;

/**
 * Parameter object yang merangkum detail error panggilan LLM eksternal
 * untuk dicatat oleh LlmQuotaService::recordError().
 */
final readonly class LlmErrorRecord
{
    public int $promptTokens;

    public int $completionTokens;

    public int $totalTokens;

    public function __construct(
        public string $source,
        public string $provider,
        public string $errorCode,
        public ?string $sessionUuid = null,
        public bool $affectsCircuit = true,
        ?LlmTokenUsage $usage = null,
    ) {
        $resolvedUsage = $usage ?? new LlmTokenUsage;
        $this->promptTokens = $resolvedUsage->promptTokens;
        $this->completionTokens = $resolvedUsage->completionTokens;
        $this->totalTokens = $resolvedUsage->totalTokens;
    }
}
