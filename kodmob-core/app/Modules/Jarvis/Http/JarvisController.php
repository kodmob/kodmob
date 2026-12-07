<?php

namespace App\Modules\Jarvis\Http;

use App\Core\Activity\Activity;
use App\Core\Ai\AiSettings;
use App\Core\Http\Controller;
use App\Modules\Jarvis\Skills\SkillRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Jarvis uçları (km_use_jarvis). Paketler becerilerini SkillRegistry'ye ekler; uçları kendilerinindir.
 *
 *   GET    /jarvis                        beceriler, yapay zekâ durumu
 *   POST   /jarvis/skills/{name}          beceriyi doğrudan çalıştır (gövde = girdi)
 */
final class JarvisController extends Controller
{
    public function overview(): array
    {
        return [
            'skills' => SkillRegistry::describe(Auth::user()),
            'ai' => AiSettings::view(),
        ];
    }

    public function skill(Request $request, string $name): mixed
    {
        SkillRegistry::authorize($name, $request->user());
        Activity::type('jarvis.skill_run');
        Activity::with(['skill' => SkillRegistry::get($name)->title()]);

        return SkillRegistry::get($name)->run($this->input($request));
    }
}
