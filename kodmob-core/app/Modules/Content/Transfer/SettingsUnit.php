<?php

namespace App\Modules\Content\Transfer;

use App\Core\Settings\SettingsRegistry;
use App\Core\Settings\SettingsService;

/** Ayarlar (gizliler hariç). Anahtar: ayarın anahtarı; görsel ayarı dosya adıyla. */
final class SettingsUnit extends Unit
{
    public function key(): string
    {
        return 'settings';
    }

    public function label(): string
    {
        return 'Ayarlar';
    }

    public function rows(Context $ctx): array
    {
        $rows = [];
        foreach (SettingsRegistry::all() as $key => $definition) {
            if ($definition->format === 'secret') {
                continue;
            }
            $value = SettingsService::instance()->get($key);
            $rows[$key] = ['value' => $definition->format === 'image' ? $ctx->mediaRef((int) $value) : $value];
        }

        return $rows;
    }

    public function write(string $key, array $row, bool $exists, Context $ctx): void
    {
        $definition = SettingsRegistry::all()[$key] ?? null;
        if (! $definition || $definition->format === 'secret') {
            return;
        }
        $value = $row['value'] ?? $definition->default;
        try {
            SettingsService::instance()->set($key, $definition->format === 'image' ? $ctx->mediaId((string) $value) : $value);
        } catch (\Throwable) {
            // Bu sitede geçersiz değer (ör. aralık dışı): eski değer kalır.
        }
    }
}
