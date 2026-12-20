<?php

namespace App\Modules\System\Console;

use App\Modules\Addresses\AddressTransfer;
use Illuminate\Console\Command;

/**
 * Adreslerin (Modules\Addresses: sitenin eklediği mahalle ve cadde / sokaklar) CSV ile içe ve dışa aktarımı; yönetimdeki
 * Adresler sayfasının yükleme sınırına takılan büyük dosya için. Dosya `.gz` ile biterse sıkıştırılmış okunur / yazılır.
 * Sütunlar `il;ilce;mahalle;sokak` (AddressTransfer). Başka site: `KODMOB_SITE=<anahtar> php artisan …`.
 */
final class AddressesCommand extends Command
{
    protected $signature = 'kodmob:addresses {action : import ya da export} {file : CSV dosyası (.csv.gz de olur)}
        {--district= : Dışa aktarmada yalnızca bu ilçe (kimlik)}
        {--all : Dışa aktarmada ilçenin hazır mahalleleri de}
        {--dry-run : İçe aktarmada yazmadan say}';

    protected $description = 'Adresleri (mahalle, cadde / sokak) CSV ile içe ya da dışa aktarır';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $gz = str_ends_with(strtolower($file), '.gz');

        return match ($this->argument('action')) {
            'export' => $this->export($file, $gz),
            'import' => $this->import($file, $gz),
            default => $this->fail('Kullanım: kodmob:addresses import|export <dosya>'),
        };
    }

    private function export(string $file, bool $gz): int
    {
        $district = $this->option('district') !== null ? (int) $this->option('district') : null;
        $out = $gz ? gzopen($file, 'wb9') : fopen($file, 'wb');
        if ($out === false) {
            $this->error("Yazılamadı: {$file}");

            return self::FAILURE;
        }
        $write = static fn (string $s) => $gz ? gzwrite($out, $s) : fwrite($out, $s);
        $write("\xEF\xBB\xBF".implode(';', AddressTransfer::COLUMNS)."\n");
        $n = 0;
        foreach (AddressTransfer::export($district, (bool) $this->option('all')) as $row) {
            $write(implode(';', array_map(static fn (string $v) => strpbrk($v, ";\"\n") !== false ? '"'.str_replace('"', '""', $v).'"' : $v, $row))."\n");
            $n++;
        }
        $gz ? gzclose($out) : fclose($out);
        $this->info("Dışa aktarıldı: {$n} satır → {$file}");

        return self::SUCCESS;
    }

    private function import(string $file, bool $gz): int
    {
        $in = is_file($file) ? ($gz ? gzopen($file, 'rb') : fopen($file, 'rb')) : false;
        if ($in === false) {
            $this->error("Dosya yok: {$file}");

            return self::FAILURE;
        }
        $lines = (static function () use ($in, $gz) {
            while (($line = $gz ? gzgets($in) : fgets($in)) !== false) {
                yield rtrim($line, "\r\n");
            }
        })();
        $dry = (bool) $this->option('dry-run');
        $result = (new AddressTransfer($dry))->lines($lines)->result();
        $gz ? gzclose($in) : fclose($in);
        $this->info(($dry ? 'Deneme (yazılmadı)' : 'İçe aktarıldı').": {$result['neighborhoods']} mahalle, {$result['streets']} cadde / sokak; {$result['skipped']} satır atlandı.");
        foreach ($result['errors'] as $error) {
            $this->warn($error);
        }

        return self::SUCCESS;
    }
}
