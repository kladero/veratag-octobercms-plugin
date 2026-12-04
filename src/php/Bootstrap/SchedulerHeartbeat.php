<?php

declare(strict_types=1);

namespace Kladero\VeraTag\Bootstrap;

/** Records that October's scheduler really ran the vera[tag] task, so the setup panel reports an observed fact. */
final readonly class SchedulerHeartbeat
{
    private const KEY = 'kladero.veratag.scheduler_run_at';
    private const FRESH_SECONDS = 300;

    public function record(): void
    {
        \Cache::forever(self::KEY, time());
    }

    public function isRecent(): bool
    {
        $at = \Cache::get(self::KEY);
        return is_int($at) && time() - $at <= self::FRESH_SECONDS;
    }
}
