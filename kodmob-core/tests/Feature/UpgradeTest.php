<?php

namespace Tests\Feature;

use App\Core\Exceptions\ValidationException;
use App\Core\Setup\FrameworkFiles;
use App\Core\Setup\FrameworkPackage;
use App\Core\Setup\Upgrader;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

/**
 * Çatı paketi ve güncelleme (kodmob:pack, kodmob:upgrade): projede değişmemiş çatı dosyası yenilenir,
 * değişmiş olanın yenisi yanına yazılır, projenin dosyasına dokunulmaz, satır sonu farkı değişiklik sayılmaz.
 */
class UpgradeTest extends TestCase
{
    private const MANIFEST = ['name' => 'kodmob', 'framework' => ['app/**', 'readme.md'], 'project' => ['app/Project/**'], 'exclude' => ['**/*.log']];

    /** @param array<string,string> $files */
    private function tree(string $dir, string $version, array $files): FrameworkFiles
    {
        File::deleteDirectory($dir);
        File::ensureDirectoryExists($dir);
        file_put_contents($dir.'/kodmob.json', json_encode(['version' => $version] + self::MANIFEST));
        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname($dir.'/'.$path));
            file_put_contents($dir.'/'.$path, $content);
        }

        return FrameworkFiles::load($dir);
    }

    public function test_exception_pattern_gives_a_path_back_to_the_framework(): void
    {
        $project = ['kodmob-frontend/src/profiles/**', '!kodmob-frontend/src/profiles/starter/**'];
        $this->assertTrue(FrameworkFiles::matches('kodmob-frontend/src/profiles/eczane/site.config.js', $project));
        $this->assertFalse(FrameworkFiles::matches('kodmob-frontend/src/profiles/starter/site.config.js', $project));
        $this->assertFalse(FrameworkFiles::matches('kodmob-frontend/src/panel/app.js', $project));
        // Yalnızca istisnası olan liste hiçbir şeye uymaz.
        $this->assertFalse(FrameworkFiles::matches('a/b.php', ['!a/**']));

        $files = new FrameworkFiles('/x', ['name' => 'kodmob', 'version' => '1.0.0', 'framework' => ['kodmob-frontend/src/**'], 'project' => $project, 'exclude' => [], 'merge' => [], 'generated' => []]);
        $this->assertTrue($files->owns('kodmob-frontend/src/profiles/starter/pages/home/index.njk'));
        $this->assertFalse($files->owns('kodmob-frontend/src/profiles/eczane/pages/home/index.njk'));
    }

    public function test_pack_and_upgrade_respect_project_changes(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $v1 = ['app/a.php' => 'a1', 'app/b.php' => 'b1', 'app/c.php' => 'c1', 'app/d.php' => 'd1', 'app/e.php' => 'e1', 'app/Project/p.php' => 'p1', 'app/debug.log' => 'x', 'readme.md' => "r1\r\nikinci\r\n"];
        $one = FrameworkPackage::build($this->tree($base.'/v1', '1.0.0', $v1), $base.'/out');
        $this->assertSame(['kodmob-1.0.0.zip', 6, '1.0.0'], [basename($one['file']), $one['count'], $one['version']], 'proje dosyası ve hariç tutulan pakete girmez');

        // Proje 1.0.0 ile kuruldu, sonra kendi değişiklikleri.
        $project = $this->tree($base.'/project', '1.0.0', $v1);
        $project->writeLock(FrameworkPackage::open($one['file'], $base.'/tmp')['lock']['files'], '1.0.0');
        file_put_contents($base.'/project/app/b.php', 'b-proje');
        file_put_contents($base.'/project/app/c.php', 'c-proje');
        unlink($base.'/project/app/d.php');
        file_put_contents($base.'/project/app/Project/p.php', 'p-proje');
        file_put_contents($base.'/project/readme.md', "r1\nikinci\n"); // yalnızca satır sonu

        $v2 = ['app/a.php' => 'a2', 'app/b.php' => 'b2', 'app/c.php' => 'c1', 'app/d.php' => 'd1', 'app/f.php' => 'f2', 'app/Project/p.php' => 'p2', 'readme.md' => "r2\n"];
        $two = FrameworkPackage::build($this->tree($base.'/v2', '2.0.0', $v2), $base.'/out');
        $upgrader = new Upgrader(FrameworkFiles::load($base.'/project'), FrameworkPackage::open($two['file'], $base.'/tmp'));

        $plan = array_column($upgrader->plan(), 'action', 'path');
        $this->assertSame([
            'app/a.php' => 'update', 'app/b.php' => 'conflict', 'app/c.php' => 'keep', 'app/d.php' => 'removed',
            'app/e.php' => 'delete', 'app/f.php' => 'add', 'readme.md' => 'update',
        ], $plan);

        $upgrader->apply($upgrader->plan());
        $read = static fn (string $path) => is_file($base.'/project/'.$path) ? file_get_contents($base.'/project/'.$path) : null;
        $this->assertSame(['a2', 'b-proje', 'b2', 'c-proje', null, null, 'f2', 'p-proje', "r2\n"], [
            $read('app/a.php'), $read('app/b.php'), $read('app/b.php'.Upgrader::NEW_SUFFIX), $read('app/c.php'),
            $read('app/d.php'), $read('app/e.php'), $read('app/f.php'), $read('app/Project/p.php'), $read('readme.md'),
        ]);
        $lock = FrameworkFiles::load($base.'/project')->lock();
        $this->assertSame('2.0.0', $lock['version']);
        $this->assertArrayNotHasKey('app/Project/p.php', $lock['files']);
        $this->assertSame('2.0.0', FrameworkFiles::load($base.'/project')->manifest['version'], 'kodmob.json da yeni sürüm');

        // İkinci kez: yalnızca bilinçli farklar kalır (çakışma yeniden yazılmaz, eşitlenmiş dosya aynı).
        $again = array_column((new Upgrader(FrameworkFiles::load($base.'/project'), FrameworkPackage::open($two['file'], $base.'/tmp')))->plan(), 'action', 'path');
        $this->assertSame(['app/b.php' => 'keep', 'app/c.php' => 'keep', 'app/d.php' => 'removed'], $again);
    }

    /**
     * Silinen çatı dosyasının boşalan klasörü de gider. Git boş klasörü izlemez, ama klasörü tarayan derleme onu yarım
     * kayıt sanıyordu (4.12 → 4.13: yasal belge `src/legal/contactNotice/`, vite/legal.js derlemeyi durdurdu).
     */
    public function test_upgrade_removes_folders_emptied_by_deleted_files(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $v1 = ['app/a.php' => 'a1', 'app/legal/old/doc.json' => '{}', 'app/legal/old/tr.html' => 'x', 'app/legal/kept/tr.html' => 'y'];
        $one = FrameworkPackage::build($this->tree($base.'/v1', '1.0.0', $v1), $base.'/out');
        $project = $this->tree($base.'/project', '1.0.0', $v1);
        $project->writeLock(FrameworkPackage::open($one['file'], $base.'/tmp')['lock']['files'], '1.0.0');
        $two = FrameworkPackage::build($this->tree($base.'/v2', '2.0.0', ['app/a.php' => 'a1', 'app/legal/kept/tr.html' => 'y2']), $base.'/out');
        $upgrader = new Upgrader(FrameworkFiles::load($base.'/project'), FrameworkPackage::open($two['file'], $base.'/tmp'));
        $upgrader->apply($upgrader->plan());

        $this->assertFileDoesNotExist($base.'/project/app/legal/old/doc.json');
        $this->assertDirectoryDoesNotExist($base.'/project/app/legal/old', 'boşalan klasör');
        $this->assertSame('y2', file_get_contents($base.'/project/app/legal/kept/tr.html'), 'dolu klasör kalır');
        $this->assertFileExists($base.'/project/kodmob.json');
    }

    /**
     * Birleştirilen dosyalar (kodmob.json `merge`, .gitignore): çatının yeni satırları bölümüyle (yorumlarıyla) projenin
     * dosyasının sonuna eklenir; projenin kendi satırları kalır, var olan satır yinelenmez, satır sonu projeninki.
     */
    public function test_upgrade_merges_ignore_files_and_keeps_project_lines(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $manifest = static fn (string $dir) => file_put_contents($dir.'/kodmob.json', json_encode(
            ['version' => basename($dir) === 'v2' ? '2.0.0' : '1.0.0', 'merge' => ['.gitignore', 'sub/.gitignore']] + self::MANIFEST
        ));
        $one = $this->tree($base.'/project', '1.0.0', [
            'app/a.php' => 'a1',
            '.gitignore' => "/release/\r\nnode_modules/\r\n\r\n# Projenin: kişisel veri\r\n/incele/\r\n",
        ]);
        $manifest($base.'/project');
        $one->writeLock(['app/a.php' => FrameworkFiles::hash($base.'/project/app/a.php')], '1.0.0');

        $this->tree($base.'/v2', '2.0.0', [
            'app/a.php' => 'a1',
            '.gitignore' => "/release/\nnode_modules/\n\n# Mobil: imza anahtarları\n/mobile/android/\n*.jks\nnode_modules/\n",
            'sub/.gitignore' => "*\n!.gitignore\n",
        ]);
        $manifest($base.'/v2');
        $package = FrameworkPackage::build(FrameworkFiles::load($base.'/v2'), $base.'/out');
        $this->assertSame(1, $package['count'], 'birleştirilen dosyalar kilitte sayılmaz');

        $upgrader = new Upgrader(FrameworkFiles::load($base.'/project'), FrameworkPackage::open($package['file'], $base.'/tmp'));
        $this->assertSame(['.gitignore' => 'merge', 'sub/.gitignore' => 'add'], array_column($upgrader->plan(), 'action', 'path'));
        $upgrader->apply($upgrader->plan());

        $this->assertSame(
            "/release/\r\nnode_modules/\r\n\r\n# Projenin: kişisel veri\r\n/incele/\r\n\r\n# Mobil: imza anahtarları\r\n/mobile/android/\r\n*.jks\r\n",
            file_get_contents($base.'/project/.gitignore')
        );
        $this->assertSame("*\n!.gitignore\n", file_get_contents($base.'/project/sub/.gitignore'));
        $this->assertArrayNotHasKey('.gitignore', FrameworkFiles::load($base.'/project')->lock()['files']);

        $again = new Upgrader(FrameworkFiles::load($base.'/project'), FrameworkPackage::open($package['file'], $base.'/tmp'));
        $this->assertSame([], $again->plan(), 'ikinci kez: eklenecek satır yok');
    }

    /**
     * Üretilen dosyalar (kodmob.json `generated`, ör. resources/messages.json): projede yeniden üretildiği için hep
     * "değişmiş" görünür; çakışma yerine yenisi yazılır, komut yeniden üretmeyi hatırlatır (kilit testi unutulursa yakalar).
     */
    public function test_generated_files_are_replaced_not_conflicted(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $manifest = static fn (string $dir, string $version) => file_put_contents($dir.'/kodmob.json', json_encode(
            ['version' => $version, 'generated' => ['app/messages.json']] + self::MANIFEST
        ));
        $v1 = $this->tree($base.'/v1', '1.0.0', ['app/messages.json' => '{"a":1}']);
        $manifest($base.'/v1', '1.0.0');
        $one = FrameworkPackage::build(FrameworkFiles::load($base.'/v1'), $base.'/out');
        $project = $this->tree($base.'/project', '1.0.0', ['app/messages.json' => '{"a":1,"proje":2}']);
        $project->writeLock(FrameworkPackage::open($one['file'], $base.'/tmp')['lock']['files'], '1.0.0');

        $this->tree($base.'/v2', '2.0.0', ['app/messages.json' => '{"a":1,"b":3}']);
        $manifest($base.'/v2', '2.0.0');
        $two = FrameworkPackage::build(FrameworkFiles::load($base.'/v2'), $base.'/out');
        $upgrader = new Upgrader(FrameworkFiles::load($base.'/project'), FrameworkPackage::open($two['file'], $base.'/tmp'));
        $this->assertSame(['app/messages.json' => 'regenerate'], array_column($upgrader->plan(), 'action', 'path'));
        $upgrader->apply($upgrader->plan());
        $this->assertSame('{"a":1,"b":3}', file_get_contents($base.'/project/app/messages.json'));
        $this->assertFileDoesNotExist($base.'/project/app/messages.json'.Upgrader::NEW_SUFFIX);
    }

    /**
     * 4.11: çatıyla gelen modüller pakete döndü. Projenin kullandığı (profil, .env ve `requires`) modül silinmez,
     * extensions/'a taşınır (projedeki değişikliğiyle); kullanılmayan ve zaten paket olarak kurulu olan silinir.
     */
    public function test_upgrade_adopts_used_legacy_modules_as_packages(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $manifest = static fn (string $dir, string $version) => file_put_contents($dir.'/kodmob.json', json_encode(
            ['version' => $version, 'name' => 'kodmob', 'framework' => ['app/**', 'kodmob-core/modules/**'], 'project' => [], 'exclude' => []]
        ));
        $tool = static fn (string $key, array $requires = []) => json_encode(['key' => $key, 'requires' => $requires]);
        $v1 = [
            'app/a.php' => 'a1',
            'kodmob-core/modules/members/kodmob-tool.json' => $tool('members'),
            'kodmob-core/modules/members/php/MembersModule.php' => 'm1',
            'kodmob-core/modules/messages/kodmob-tool.json' => $tool('messages', ['members']),
            'kodmob-core/modules/messages/php/MessagesModule.php' => 'g1',
            'kodmob-core/modules/news/kodmob-tool.json' => $tool('news'),
            'kodmob-core/modules/news/php/NewsModule.php' => 'n1',
            'kodmob-core/modules/tasks/kodmob-tool.json' => $tool('tasks'),
        ];
        $this->tree($base.'/v1', '1.0.0', $v1);
        $manifest($base.'/v1', '1.0.0');
        $one = FrameworkPackage::build(FrameworkFiles::load($base.'/v1'), $base.'/out');
        $this->tree($base.'/project', '1.0.0', $v1 + [
            'kodmob-frontend/src/profiles/ofis/site.config.js' => "export const SITE = {\n    modules: ['blog', 'messages'],\n};\n",
            'kodmob-core/.env' => "APP_ENV=local\nKODMOB_MODULES=tasks\n",
            'kodmob-core/extensions/tasks/kodmob-tool.json' => $tool('tasks'),
        ]);
        $manifest($base.'/project', '1.0.0');
        $project = FrameworkFiles::load($base.'/project');
        $project->writeLock(FrameworkPackage::open($one['file'], $base.'/tmp')['lock']['files'], '1.0.0');
        file_put_contents($base.'/project/kodmob-core/modules/members/php/MembersModule.php', 'm-proje');

        $this->tree($base.'/v2', '2.0.0', ['app/a.php' => 'a2']);
        $manifest($base.'/v2', '2.0.0');
        $two = FrameworkPackage::build(FrameworkFiles::load($base.'/v2'), $base.'/out');
        $upgrader = new Upgrader(FrameworkFiles::load($base.'/project'), FrameworkPackage::open($two['file'], $base.'/tmp'));
        $plan = array_column($upgrader->plan(), 'action', 'path');
        $this->assertSame('adopt', $plan['kodmob-core/modules/messages/php/MessagesModule.php']);
        $this->assertSame('adopt', $plan['kodmob-core/modules/members/php/MembersModule.php'], 'messages members\'a takılı; değişmiş dosyası da taşınır');
        $this->assertSame('delete', $plan['kodmob-core/modules/news/php/NewsModule.php'], 'kullanılmayan modül');
        $this->assertSame('delete', $plan['kodmob-core/modules/tasks/kodmob-tool.json'], 'paket olarak zaten kurulu');

        $upgrader->apply($upgrader->plan());
        $this->assertSame('m-proje', file_get_contents($base.'/project/kodmob-core/extensions/members/php/MembersModule.php'));
        $this->assertFileExists($base.'/project/kodmob-core/extensions/messages/kodmob-tool.json');
        $this->assertDirectoryDoesNotExist($base.'/project/kodmob-core/extensions/news');
        $this->assertDirectoryDoesNotExist($base.'/project/kodmob-core/modules', 'boşalan eski klasör kalkar');
        $this->assertSame('a2', file_get_contents($base.'/project/app/a.php'));
    }

    /** Komutlar: paket, kilit, deneme (yazmadan), güncelleme; --root ile başka bir depoda. */
    public function test_commands_pack_lock_and_upgrade(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $this->tree($base.'/v1', '1.0.0', ['app/a.php' => 'a1']);
        $this->tree($base.'/project', '1.0.0', ['app/a.php' => 'a1']);
        $this->artisan('kodmob:lock', ['--root' => $base.'/project'])->assertExitCode(0);
        $this->artisan('kodmob:lock', ['--root' => $base.'/project'])->assertExitCode(1);
        $this->tree($base.'/v2', '2.0.0', ['app/a.php' => 'a2', 'app/b.php' => 'b2']);
        $this->artisan('kodmob:pack', ['--root' => $base.'/v2', '--out' => $base.'/out'])->assertExitCode(0);
        $zip = $base.'/out/kodmob-2.0.0.zip';

        $this->artisan('kodmob:upgrade', ['--root' => $base.'/project', '--from' => $zip, '--dry-run' => true])
            ->expectsOutputToContain('Çatı 1.0.0 → 2.0.0')->assertExitCode(0);
        $this->assertSame('a1', file_get_contents($base.'/project/app/a.php'));
        $this->artisan('kodmob:upgrade', ['--root' => $base.'/project', '--from' => $zip])->assertExitCode(0);
        $this->assertSame(['a2', 'b2'], [file_get_contents($base.'/project/app/a.php'), file_get_contents($base.'/project/app/b.php')]);
        $this->assertSame([], glob($this->app->storagePath('framework').'/kodmob-upgrade-*'), 'açılan paket silinir');
    }

    /**
     * Yükseltici önce kendini yeniler: paketteki Upgrader projedekinden farklıysa yerine konur, plan yeni süreçte onunla
     * çıkar (4.10 → 4.11'de eski yükseltici kullanılan modülleri taşımayı bilmiyordu). Denemede eski hali geri gelir.
     */
    public function test_upgrade_renews_the_upgrader_first(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $self = 'kodmob-core/app/Core/Setup/Upgrader.php';
        $manifest = ['name' => 'kodmob', 'framework' => ['app/**', 'kodmob-core/**'], 'project' => [], 'exclude' => []];
        foreach (['project' => ['1.0.0', 'eski'], 'v2' => ['2.0.0', 'yeni']] as $dir => [$version, $upgrader]) {
            $this->tree($base.'/'.$dir, $version, ['app/a.php' => 'a'.$version, $self => $upgrader]);
            file_put_contents($base.'/'.$dir.'/kodmob.json', json_encode(['version' => $version] + $manifest));
        }
        $this->artisan('kodmob:lock', ['--root' => $base.'/project'])->assertExitCode(0);
        $this->artisan('kodmob:pack', ['--root' => $base.'/v2', '--out' => $base.'/out'])->assertExitCode(0);
        $zip = $base.'/out/kodmob-2.0.0.zip';

        $this->artisan('kodmob:upgrade', ['--root' => $base.'/project', '--from' => $zip, '--dry-run' => true])
            ->expectsOutputToContain('Yükseltici paketteki sürümüyle yenilendi')->assertExitCode(0);
        $this->assertSame(['eski', 'a1.0.0'], [file_get_contents($base.'/project/'.$self), file_get_contents($base.'/project/app/a.php')], 'denemede hiçbir şey değişmez');

        $this->artisan('kodmob:upgrade', ['--root' => $base.'/project', '--from' => $zip])->assertExitCode(0);
        $this->assertSame(['yeni', 'a2.0.0'], [file_get_contents($base.'/project/'.$self), file_get_contents($base.'/project/app/a.php')]);
        $this->assertSame('2.0.0', json_decode((string) file_get_contents($base.'/project/kodmob.lock.json'), true)['version']);
    }

    /** Paket diskteki dosyaları alır: aynı depoda commit'lenmemiş (yarım kalmış) iş pakete ve projelere sızmasın. */
    public function test_pack_refuses_uncommitted_framework_files(): void
    {
        $dir = $this->storage.'/dirty-'.uniqid();
        $this->tree($dir, '1.0.0', ['app/a.php' => 'a1', 'app/Project/p.php' => 'p1']);
        $git = static function (string ...$args) use ($dir): void {
            $process = new Process(['git', '-c', 'user.name=t', '-c', 'user.email=t@example.com', '-c', 'core.autocrlf=false', ...$args], $dir);
            $process->mustRun();
        };
        $git('init', '-q');
        $git('add', '-A');
        $git('commit', '-q', '-m', 'ilk');
        $this->assertSame([], FrameworkPackage::uncommitted(FrameworkFiles::load($dir)));
        $this->artisan('kodmob:pack', ['--root' => $dir, '--out' => $dir.'/out'])->assertExitCode(0);

        // Değişmiş ve izlenmeyen çatı dosyası durdurur; projenin dosyası (app/Project) ve paketin çıktısı sayılmaz.
        file_put_contents($dir.'/app/a.php', 'a2-yarım');
        File::ensureDirectoryExists($dir.'/app/yeni');
        file_put_contents($dir.'/app/yeni/modul.php', 'yarım');
        file_put_contents($dir.'/app/Project/p.php', 'p2');
        $this->assertSame(['app/a.php', 'app/yeni/modul.php'], FrameworkPackage::uncommitted(FrameworkFiles::load($dir)));
        $this->artisan('kodmob:pack', ['--root' => $dir, '--out' => $dir.'/out'])
            ->expectsOutputToContain('2 çatı dosyası commit\'lenmemiş')->assertExitCode(1);
        $this->artisan('kodmob:pack', ['--root' => $dir, '--out' => $dir.'/out', '--allow-dirty' => true])->assertExitCode(0);

        // Sürüm numarası (kodmob.json) da pakete girer: commit'lenmemişse durur.
        $git('add', '-A');
        $git('commit', '-q', '-m', 'iki');
        file_put_contents($dir.'/kodmob.json', json_encode(['version' => '1.0.1'] + self::MANIFEST));
        $this->assertSame(['kodmob.json'], FrameworkPackage::uncommitted(FrameworkFiles::load($dir)));
    }

    /** Zip'siz güncelleme: çatının kaynak deposu (.kodmob-source) commit'lenmiş haliyle paket olur; etiket önceliklidir. */
    public function test_upgrade_from_source_repository_uses_committed_state(): void
    {
        $source = $this->storage.'/source-'.uniqid();
        $this->tree($source, '1.0.0', ['app/a.php' => 'a1', 'app/Project/p.php' => 'kaynak']);
        file_put_contents($source.'/'.FrameworkPackage::SOURCE_MARKER, 'kaynak');
        $git = static function (string ...$args) use ($source): void {
            (new Process(['git', '-c', 'user.name=t', '-c', 'user.email=t@example.com', '-c', 'core.autocrlf=false', ...$args], $source))->mustRun();
        };
        $git('init', '-q');
        $git('add', '-A');
        $git('commit', '-q', '-m', 'ilk');
        $git('tag', 'v1.0.0');
        // Etiketten sonra commit'lenmiş ve commit'lenmemiş değişiklik: ikisi de v1.0.0 paketine girmez.
        file_put_contents($source.'/app/a.php', 'a2');
        $git('commit', '-qam', 'iki');
        file_put_contents($source.'/app/b.php', 'yarım');

        $project = $this->tree($this->storage.'/target-'.uniqid(), '0.9.0', ['app/a.php' => 'a0', 'app/Project/p.php' => 'proje']);
        $project->writeLock($project->scan(), '0.9.0');

        $package = FrameworkPackage::open($source, $this->storage);
        $this->assertSame('v1.0.0', $package['ref']);
        $this->assertSame('1.0.0', $package['lock']['version']);
        $this->assertSame(['app/a.php'], array_keys($package['lock']['files']), 'proje dosyası ve yarım iş pakette yok');
        (new Upgrader($project, $package))->apply((new Upgrader($project, $package))->plan());
        $this->assertSame('a1', file_get_contents($project->root.'/app/a.php'));
        $this->assertSame('proje', file_get_contents($project->root.'/app/Project/p.php'));
        File::deleteDirectory($package['dir']);

        // Açık ref: o commit'in hali.
        $head = FrameworkPackage::open($source, $this->storage, 'HEAD');
        $this->assertSame('a2', file_get_contents($head['dir'].'/app/a.php'));
        $this->assertFileDoesNotExist($head['dir'].'/app/b.php');
        File::deleteDirectory($head['dir']);
    }

    /** Deponun kendi kodmob.json'u: paketler çatının değil (Keşfet'ten kurulur), yerel veritabanı gelmez. */
    public function test_repository_manifest_keeps_packages_out_of_the_framework(): void
    {
        $framework = FrameworkFiles::load(dirname(base_path()));
        // Paketler (Kodmob'unkiler dahil) çatının dosyası değildir: Keşfet'ten kurulur, kodmob:upgrade dokunmaz.
        foreach (glob(base_path('extensions/*/kodmob-tool.json')) ?: [] as $file) {
            $path = 'kodmob-core/extensions/'.basename(dirname($file)).'/kodmob-tool.json';
            $this->assertFalse($framework->owns($path), "{$path} çatının dosyası olmamalı");
        }
        $this->assertTrue($framework->owns('kodmob-core/extensions/README.md'));
        // Modüllerin içe aktardığı SDK'lar ve service worker çatınındır (güncellemede gelmezse yeni araçlar projede yok).
        foreach (['kodmob-frontend/public/sdk/site.js', 'kodmob-frontend/public/panel/sdk.js', 'kodmob-frontend/public/sw.js', 'kodmob-frontend/public/offline.html'] as $path) {
            $this->assertTrue($framework->owns($path), "{$path} çatının dosyası olmalı");
        }
        $this->assertFalse($framework->owns('kodmob-frontend/public/.htaccess'), 'kök .htaccess projenindir (yönlendirmeleri projeye göre)');
        $this->assertFalse($framework->owns('kodmob-core/database/database.sqlite'), 'yerel veritabanı pakete girmez');
        $this->assertFalse($framework->owns('kodmob-core/app/Project/Ornek.php'), 'projenin dosyası çatının değil');
        // .gitignore'lar birleştirilerek gelir (yeni klasörün kuralı projeye ulaşsın; projenin satırları kalsın).
        $root = dirname(base_path());
        $this->assertContains('.gitignore', $framework->manifest['merge']);
        foreach ($framework->manifest['merge'] as $path) {
            $this->assertFileExists($root.'/'.$path);
            $this->assertFalse($framework->owns($path), "{$path} birleştirilir, kilitte değil");
        }
        $ignores = array_merge(glob($root.'/.gitignore') ?: [], glob($root.'/kodmob-{core,frontend}/.gitignore', GLOB_BRACE) ?: [], glob($root.'/kodmob-core/storage/{,*/,*/*/,*/*/*/}.gitignore', GLOB_BRACE) ?: []);
        foreach ($ignores as $file) {
            $path = str_replace('\\', '/', substr($file, strlen($root) + 1));
            $this->assertTrue(in_array($path, $framework->manifest['merge'], true) || $framework->owns($path), "{$path} güncellemeyle projeye ulaşmalı (kodmob.json merge)");
        }
    }

    public function test_upgrade_needs_a_lock_and_a_safe_package(): void
    {
        $base = $this->storage.'/upgrade-'.uniqid();
        $package = FrameworkPackage::build($this->tree($base.'/v1', '1.0.0', ['app/a.php' => 'a1']), $base.'/out');
        try {
            (new Upgrader($this->tree($base.'/project', '1.0.0', ['app/a.php' => 'a1']), FrameworkPackage::open($package['file'], $base.'/tmp')))->plan();
            $this->fail('kilitsiz proje güncellenmemeli');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('kodmob:lock', $e->getMessage());
        }

        $zip = new ZipArchive;
        $zip->open($base.'/evil.zip', ZipArchive::CREATE);
        $zip->addFromString('../evil.php', '<?php');
        $zip->close();
        $this->expectException(ValidationException::class);
        FrameworkPackage::open($base.'/evil.zip', $base.'/tmp');
    }
}
