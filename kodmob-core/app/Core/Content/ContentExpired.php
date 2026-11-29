<?php

namespace App\Core\Content;

/**
 * Süresi dolan kayıtlar (ContentLifecycle): sahibine haber veren modül dinler (Modules\Members: üyenin cihazlarına
 * anlık bildirim).
 */
final class ContentExpired
{
    /** @param list<int> $ids */
    public function __construct(
        public readonly string $postType,
        public readonly array $ids,
    ) {}
}
