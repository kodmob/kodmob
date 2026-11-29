<?php

namespace App\Core\Content;

/**
 * Panel bir kaydı onayladı ya da reddetti (ContentType::review): sahibine haber veren modül dinler (Modules\Members:
 * üyenin cihazlarına anlık bildirim).
 */
final class ContentReviewed
{
    public function __construct(
        public readonly ContentType $type,
        public readonly Record $record,
        public readonly bool $approved,
    ) {}
}
