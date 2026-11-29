<?php

namespace App\Core\Content;

use App\Core\Support\Clock;

/**
 * Kayıtların süresi (ContentType::memberEntry `days`): bitiş anı geçen yayındaki kayıt `expired` olur; sitedeki
 * listeden ve sayfa önbelleğinden düşer, üye "Kayıtlarım"dan yeniler. Zamanlanmış görev (Core\Jobs\Scheduler, 15
 * dakikada bir); bir turda en çok 500 kayıt (kalan sonraki turda).
 */
final class ContentLifecycle
{
    /** @return int süresi dolan kayıt sayısı */
    public static function expire(): int
    {
        $count = 0;
        foreach (ContentRepository::expiring(Clock::now()) as $postType => $ids) {
            $type = Types::forPostType($postType);
            foreach ($ids as $id) {
                ContentRepository::update($id, $postType, ['status' => 'expired']);
                $count++;
            }
            $type?->expired($ids);
        }

        return $count;
    }
}
