<?php

namespace App\Core\Planning;

/**
 * Planlanabilir işin bir turdaki sonucu (Core\Planning\PlannedAction::$run).
 *
 *   done     bitti; `message` ve isteğe bağlı `link` (ör. paylaşımın adresi) planlayıcının kaydına yazılır
 *   running  sürüyor; planlayıcı `state`'i saklar, sonraki turda işe geri verir. `progress` 0–100
 *   failed   olmadı; `message` nedenini söyler (planlayıcı yeniden deneyebilir)
 */
final readonly class PlannedResult
{
    public const STATUSES = ['done', 'running', 'failed'];

    /** @param  array<string, mixed>  $state */
    private function __construct(
        public string $status,
        public string $message = '',
        public array $state = [],
        public int $progress = 0,
        public string $link = '',
    ) {}

    public static function done(string $message = '', string $link = ''): self
    {
        return new self('done', $message, [], 100, $link);
    }

    /** @param  array<string, mixed>  $state */
    public static function running(array $state, string $message = '', int $progress = 0): self
    {
        return new self('running', $message, $state, max(0, min(99, $progress)));
    }

    public static function failed(string $message): self
    {
        return new self('failed', $message);
    }

    /** @return array{status:string,message:string,state:array<string,mixed>,progress:int,link:string} */
    public function toArray(): array
    {
        return ['status' => $this->status, 'message' => $this->message, 'state' => $this->state, 'progress' => $this->progress, 'link' => $this->link];
    }
}
