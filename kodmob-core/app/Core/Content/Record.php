<?php

namespace App\Core\Content;

/**
 * `contents` tablosundaki bir kayıt (proje, hizmet, referans). Veri tek JSON
 * sütunundadır: [ ortak alanlar…, 'i18n' => [ 'tr' => [...], 'en' => …, 'de' => … ] ].
 * Sahip (`ownerType` / `ownerId`: üyenin kaydı), yayın ve bitiş anı ayrı sütunlarda (ContentType::memberEntry).
 */
final class Record
{
    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly string $status,
        public readonly int $position,
        public readonly array $data,
        public readonly string $createdAt,
        public readonly string $updatedAt,
        public readonly ?string $ownerType = null,
        public readonly ?int $ownerId = null,
        public readonly ?string $publishedAt = null,
        public readonly ?string $expiresAt = null,
        public readonly ?string $reviewNote = null,
    ) {}

    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (string) $row['type'],
            (string) $row['status'],
            (int) $row['position'],
            json_decode((string) $row['data'], true) ?: [],
            (string) $row['created_at'],
            (string) $row['updated_at'],
            isset($row['owner_type']) ? (string) $row['owner_type'] : null,
            isset($row['owner_id']) ? (int) $row['owner_id'] : null,
            isset($row['published_at']) ? (string) $row['published_at'] : null,
            isset($row['expires_at']) ? (string) $row['expires_at'] : null,
            isset($row['review_note']) ? (string) $row['review_note'] : null,
        );
    }

    /** Üyenin kaydı mı. */
    public function ownedBy(string $type, int $id): bool
    {
        return $this->ownerType === $type && $this->ownerId === $id;
    }
}
