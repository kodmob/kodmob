<?php

/*
 * Projenin kendi statik analiz baseline'ı (isteğe bağlı; phpstan.neon bu dosyayı içerir). phpstan-baseline.neon
 * çatının dosyasıdır, projede değiştirilmez; projenin eski uyarıları (app/Project, projenin kendi paketi)
 * phpstan-project.neon'a alınır. O dosya projenindir: kodmob:upgrade dokunmaz. Üretmek ya da yenilemek:
 *
 *   vendor/bin/phpstan analyse --memory-limit=1G --generate-baseline phpstan-project.neon
 */
$file = __DIR__.'/phpstan-project.neon';

return is_file($file) ? ['includes' => [$file]] : [];
