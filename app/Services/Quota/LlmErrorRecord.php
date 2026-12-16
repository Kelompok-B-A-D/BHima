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
        int $promptTokens = 0,
        int $completionTokens = 0,
        int $totalTokens = 0,
    ) {
        $this->promptTokens = max(0, $promptTokens);
        $this->completionTokens = max(0, $completionTokens);
        $this->totalTokens = $totalTokens > 0
            ? $totalTokens
            : ($this->promptTokens + $this->completionTokens);
    }
}
