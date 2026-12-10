<?php

namespace Tests\Feature;

use App\Core\Content\Owners;
use App\Core\Security\Roles;
use App\Core\Support\Options;
use App\Modules\Auth\Models\User;
use App\Modules\Users\MemberMove;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Site üyeliğinin üyeleri tek kimliğe (6.0 aşama 3b, K8, G4, K44, K47). Paket çekirdeğin testlerinde kurulu değil:
 * tabloları burada paketin şemasıyla (gereken sütunlar) açılır.
 */
class MemberMoveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('member_notifications');
        Schema::dropIfExists('members');
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->nullable()->unique();
            $table->string('password')->nullable();
            $table->string('google_id', 64)->nullable();
            $table->string('apple_id', 64)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('locale', 10)->default('');
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('consent_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->string('username', 40)->nullable();
            $table->string('phone', 20)->nullable();
            $table->dateTime('phone_verified_at')->nullable();
            $table->unsignedBigInteger('avatar_id')->nullable();
            $table->text('profile')->nullable();
            $table->text('privacy')->nullable();
            $table->text('roles')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
        });
        Schema::create('member_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id');
            $table->string('type', 40);
            $table->string('title', 190);
            $table->string('body', 500)->default('');
            $table->string('url', 500)->default('');
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at');
        });
    }

    private function member(array $values): int
    {
        return (int) DB::table('members')->insertGetId($values + ['name' => 'Üye', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_members_become_people_and_their_things_follow(): void
    {
        $this->as('editor', 'mevcut');
        // Panel kullanıcısıyla aynı, doğrulanmış e-posta: birleşir (kişinin rolü ve şifresi değişmez).
        $merged = $this->member(['name' => 'Mevcut Kişi', 'email' => 'mevcut@kodmob.test', 'email_verified_at' => now(), 'phone' => '+905320000001',
            'phone_verified_at' => now(), 'google_id' => 'g-1', 'password' => Hash::make('baska-sifre-123')]);
        // Aynı e-posta ama doğrulanmamış: birleşmez, e-postasız ayrı kişi (K47).
        $this->as('author', 'yazar');
        $separated = $this->member(['name' => 'Sahte', 'email' => 'yazar@kodmob.test', 'username' => 'sahte', 'password' => Hash::make('x-sifre-12345')]);
        // Yeni kişi: şifresi olduğu gibi, kullanıcı adı alınmışsa addan, Apple hesabı bağlı, portal rolü tanımsız (rapor).
        $this->as('editor', 'ayse');
        $new = $this->member(['name' => 'Ayşe Yılmaz', 'email' => 'Ayse@Ornek.test', 'email_verified_at' => now(), 'username' => 'ayse',
            'password' => Hash::make('ayse-sifre-123'), 'apple_id' => 'a-1', 'roles' => json_encode(['pharmacist', 'chamber_admin']),
            'profile' => json_encode(['bio' => 'Merhaba']), 'locale' => 'en']);
        // Telefonla gelmiş, e-postasız, kapalı üye.
        $phone = $this->member(['name' => 'Telefonlu', 'phone' => '+905320000002', 'phone_verified_at' => now(), 'status' => 'disabled']);

        // Üyenin kaydı, görseli, anlık bildirim aboneliği ve bildirimi.
        $content = (int) DB::table('contents')->insertGetId(['type' => 'ilan', 'title' => 'İlan', 'data' => '{}', 'owner_type' => 'member', 'owner_id' => $new, 'created_at' => now(), 'updated_at' => now()]);
        $media = (int) DB::table('media')->insertGetId(['path' => '2026/12', 'file' => 'a.jpg', 'mime' => 'image/jpeg', 'sizes' => '[]', 'alts' => '{}', 'member_id' => $new, 'created_at' => now()]);
        DB::table('push_subscriptions')->insert(['owner_type' => 'member', 'owner_id' => $new, 'endpoint' => 'https://push.test/1', 'endpoint_hash' => hash('sha256', 'p1'), 'p256dh' => 'k', 'auth' => 'a', 'created_at' => now()]);
        DB::table('member_notifications')->insert(['member_id' => $new, 'type' => 'content.approved', 'title' => 'İlanınız yayında', 'body' => 'İlan', 'url' => '/ilan/1', 'read_at' => now(), 'created_at' => now()]);

        $report = MemberMove::run();
        $this->assertSame(3, $report['moved']);
        $this->assertSame(1, $report['merged']);
        $this->assertSame([['member' => $separated, 'email' => 'yazar@kodmob.test']], $report['separated']);
        $this->assertSame([['member' => $new, 'roles' => ['pharmacist', 'chamber_admin']]], $report['roles']);
        $this->assertSame(4, Options::get(MemberMove::REPORT)['moved'] + Options::get(MemberMove::REPORT)['merged']);

        // Birleşen: kişinin boş alanları doldu, rolü ve şifresi aynı; Google hesabı bağlı.
        $mevcut = User::query()->where('username', 'mevcut')->firstOrFail();
        $this->assertSame('editor', $mevcut->role);
        $this->assertTrue(Hash::check('gizli-sifre-123', (string) $mevcut->getAuthPassword()));
        $this->assertSame('+905320000001', $mevcut->phone);
        $this->assertSame((int) $mevcut->id, MemberMove::userOf($merged));
        $this->assertSame((int) $mevcut->id, (int) DB::table('user_identities')->where('method', 'google')->where('subject', 'g-1')->value('user_id'));

        // Ayrılan: e-postasız ayrı kişi; yazarın hesabı değişmedi.
        $ayrik = User::query()->findOrFail(MemberMove::userOf($separated));
        $this->assertNull($ayrik->email);
        $this->assertSame(Roles::MEMBER, $ayrik->role);
        $this->assertNotSame($this->userId('yazar'), (int) $ayrik->id);
        $this->assertSame('sahte', $ayrik->username);

        // Yeni: kullanıcı adı alınmıştı (panelde ayse var), addan türedi; şifre ve dil taşındı; rolü Üye.
        $ayse = User::query()->findOrFail(MemberMove::userOf($new));
        $this->assertSame('ayse-yilmaz', $ayse->username);
        $this->assertSame('ayse@ornek.test', $ayse->email);
        $this->assertTrue(Hash::check('ayse-sifre-123', (string) $ayse->getAuthPassword()));
        $this->assertSame(['en', Roles::MEMBER, ['bio' => 'Merhaba']], [$ayse->locale, $ayse->role, $ayse->profile]);
        $this->assertNotNull($ayse->email_verified_at);
        $this->assertSame('apple', DB::table('user_identities')->where('user_id', $ayse->id)->value('method'));

        // Telefonla gelen, kapalı: e-postasız, pasif.
        $tel = User::query()->findOrFail(MemberMove::userOf($phone));
        $this->assertSame(['+905320000002', 'passive'], [$tel->phone, $tel->status]);
        $this->assertNull($tel->email);
        $this->assertNull($tel->getAuthPassword());

        // Üyenin şeyleri kişiye.
        $this->assertSame(['user', (int) $ayse->id], [DB::table('contents')->where('id', $content)->value('owner_type'), (int) DB::table('contents')->where('id', $content)->value('owner_id')]);
        $this->assertSame((int) $ayse->id, (int) DB::table('media')->where('id', $media)->value('user_id'));
        $this->assertSame((int) $ayse->id, (int) DB::table('push_subscriptions')->where('owner_type', 'user')->value('owner_id'));
        $note = DB::table('notifications')->where('user_id', $ayse->id)->first();
        $this->assertSame(['content.approved', 'İlanınız yayında', 'İlan', '/ilan/1'], [$note->type, $note->title, $note->message, $note->url]);
        $this->assertTrue((bool) $note->is_read);
        $this->assertSame('app', $note->surface, 'kişisel bildirim app\'in zilinde (K56)');

        // 3f3b'den önce taşınanları göç işaretler: üyeden geleni app'e, kişinin öbür bildirimi yönetimde kalır.
        DB::table('notifications')->where('id', $note->id)->update(['surface' => 'manage']);
        $own = DB::table('notifications')->insertGetId(['user_id' => $ayse->id, 'surface' => 'manage', 'type' => 'brief.received', 'title' => 'Yeni talep', 'is_read' => 0, 'created_at' => now()]);
        (require database_path('migrations/2026_12_09_000700_notification_surface.php'))->up();
        $this->assertSame(['app', 'manage'], [DB::table('notifications')->where('id', $note->id)->value('surface'), DB::table('notifications')->where('id', $own)->value('surface')]);

        // Yeniden çalıştırmak güvenli: taşınan yeniden taşınmaz.
        $people = User::query()->count();
        $this->assertSame(0, MemberMove::run()['moved']);
        $this->assertSame($people, User::query()->count());
    }

    public function test_old_backups_find_moved_members_and_names_follow(): void
    {
        $this->as('editor', 'sahip');
        $key = hash('sha256', 'sahip@kodmob.test');
        // 6.0 öncesinin yedeğindeki üye sahipliği: anahtar aynı biçimde, kişiye bulunur.
        $this->assertSame([7 => ['type' => 'user', 'id' => $this->userId('sahip')]], Owners::find([7 => ['type' => 'member', 'key' => $key]]));
        $this->assertSame(['user:'.$this->userId('sahip') => 'Sahip'], Owners::names([['type' => 'user', 'id' => $this->userId('sahip')]]));
    }
}
