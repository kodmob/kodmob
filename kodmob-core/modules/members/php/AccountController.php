<?php

namespace Kodmob\Members;

use App\Core\Content\Locales;
use App\Core\Exceptions\DomainException;
use App\Core\Http\Controller;
use App\Modules\Site\Render\ModulePages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Üye paneli (Hesabım; AccountPages): menü ve sayfaların parçası, oturumdaki üyeye göre.
 *
 *   GET /members/account?org=&locale=              { member, pages, orgs, org, invites, orgs_mode }
 *   GET /members/account/pages/{key}?org=&locale=  { key, html, script, style, strings } (koşul tutmuyorsa 404)
 *
 * `org`: seçili kurum (üye değilse ilk kurumu). Kurumlar sitede kapalıysa `orgs` boş, `org` null.
 */
final class AccountController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $member = $this->member($request);
        [$orgs, $org] = $this->orgs($request, $member);

        return $this->noStore([
            'member' => Members::present($member),
            'pages' => AccountPages::visible($member, $org, $this->locale($request)),
            'orgs' => $orgs,
            'org' => $org,
            'invites' => Organizations::enabled() ? count(Organizations::invitesFor($member)) : 0,
            'orgs_mode' => Organizations::mode(),
        ]);
    }

    public function page(Request $request, string $key): JsonResponse
    {
        $member = $this->member($request);
        [, $org] = $this->orgs($request, $member);
        $page = AccountPages::find($key, $member, $org);
        $part = $page ? ModulePages::part($page['module'], $page['page'], $this->locale($request)) : null;
        if ($part === null) {
            throw new DomainException('km_account_page_missing', 'Bu sayfa yok ya da hesabınıza açık değil.', 404);
        }
        unset($part['module']);

        return $this->noStore(['key' => $key] + $part);
    }

    /**
     * Üyenin kurumları ve seçili kurum (istekteki `org`, değilse ilki).
     *
     * @return array{0:list<array<string,mixed>>,1:array{id:int,name:string,role:string,title:string}|null}
     */
    private function orgs(Request $request, array $member): array
    {
        if (! Organizations::enabled()) {
            return [[], null];
        }
        $orgs = Organizations::forMember((int) $member['id']);
        $wanted = (int) $request->query('org', '0');
        $org = null;
        foreach ($orgs as $row) {
            if ($row['id'] === $wanted) {
                $org = $row;
            }
        }
        $org ??= $orgs[0] ?? null;

        return [$orgs, $org ? ['id' => $org['id'], 'name' => $org['name'], 'role' => $org['role'], 'title' => $org['title']] : null];
    }

    private function locale(Request $request): string
    {
        $locale = strtolower(trim((string) $request->query('locale', '')));

        return in_array($locale, Locales::all(), true) ? $locale : Locales::default();
    }

    private function member(Request $request): array
    {
        return Members::current($request) ?? throw new DomainException('km_member_unauthenticated', 'Oturumunuz kapanmış. Yeniden giriş yapın.', 401);
    }
}
