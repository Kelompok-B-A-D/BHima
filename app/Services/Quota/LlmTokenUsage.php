<?php

namespace App\Services\Quota;

/**
 * Value object jumlah token pemakaian LLM dengan normalisasi nilai non-negatif.
 */
final readonly class LlmTokenUsage
{
    public int $promptTokens;

    public int $completionTokens;

    public int $totalTokens;

    public function __construct(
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
