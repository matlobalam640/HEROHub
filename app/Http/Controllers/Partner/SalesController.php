<?php

namespace App\Http\Controllers\Partner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Partner\Concerns\ResolvesPartner;
use App\Models\PartnerSale;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SalesController extends Controller
{
    use ResolvesPartner;

    public function index(Request $request): View
    {
        $partner = $this->requirePartner($request);
        $search = trim((string) $request->query('q', ''));

        $sales = PartnerSale::query()
            ->where('partner_id', $partner->id)
            ->with(['plan', 'membership.members'])
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->whereHas('plan', fn ($p) => $p->where('name', 'like', $like)->orWhere('code', 'like', $like))
                        ->orWhereHas('membership', function ($m) use ($like) {
                            $m->where('membership_number', 'like', $like)
                                ->orWhere('status', 'like', $like)
                                ->orWhereHas('members', function ($mem) use ($like) {
                                    $mem->where('first_name', 'like', $like)
                                        ->orWhere('last_name', 'like', $like)
                                        ->orWhere('email', 'like', $like)
                                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]);
                                });
                        });
                });
            })
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('partner.sales.index', [
            'partner' => $partner,
            'sales' => $sales,
            'search' => $search,
        ]);
    }
}
