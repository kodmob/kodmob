<?php

/*
 * Komutlar (SSH varsa; yoksa aynı işler /api/v1/setup ve panelden yapılır) birer sınıf:
 * app/Modules/System/Console/<Ad>Command.php (Laravel bootstrap/app.php'de bulur). Modülün komutu modülün
 * kancasında (ör. nöbet paketi). Zamanlanmış görevler modüllerdedir (Core\Hooks\Schedules); cron:
 *   * * * * * php /home/kullanici/kodmob-core/artisan schedule:run >> /dev/null 2>&1
 */
