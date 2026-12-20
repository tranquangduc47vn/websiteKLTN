<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OrderRefundService;
use App\Services\OrderReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReturnController extends Controller
{
    public function __construct(
        private readonly OrderReturnService $returns,
        private readonly OrderRefundService $refunds,
    ) {
    }

    public function index(): View
    {
        $user = $this->user();

        return view('site.user.returns.index', [
            'sf_temp' => 'site/user/index.php',
            'returns' => $this->returns->customerList((int) $user->id),
            'ready' => $this->returns->tableReady(),
        ]);
    }

    public function create(int $orderId): View|RedirectResponse
    {
        $user = $this->user();
        $lines = $this->returns->returnableLines($user, $orderId);
        if ($lines === []) {
            return redirect()->to(url('user/returns'))->with('message_fail', 'Đơn này chưa đủ điều kiện trả hàng.');
        }

        return view('site.user.returns.create', [
            'sf_temp' => 'site/user/index.php',
            'order_id' => $orderId,
            'lines' => $lines,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user();
        $quantities = [];
        foreach ((array) $request->input('qty', []) as $itemId => $qty) {
            $quantities[(int) $itemId] = (int) $qty;
        }
        $files = $request->file('evidence', []);
        $result = $this->returns->create(
            $user,
            (int) $request->input('order_id', 0),
            $quantities,
            (string) $request->input('reason', ''),
            (string) $request->input('note', ''),
            is_array($files) ? $files : []
        );

        if (! $result['ok']) {
            return back()->withInput()->with('message_fail', $result['message']);
        }

        return redirect()->to(url('user/returns/' . (int) $result['id']))->with('message_success', $result['message']);
    }

    public function show(int $id): View
    {
        $detail = $this->returns->customerDetail($this->user(), $id);
        if ($detail === null) {
            abort(404);
        }

        return view('site.user.returns.show', [
            'sf_temp' => 'site/user/index.php',
            'detail' => $detail,
            'refund' => $this->refunds->customerForReturn((int) $this->user()->id, $id),
        ]);
    }

    public function cancel(int $id): RedirectResponse
    {
        $result = $this->returns->cancel($this->user(), $id);

        return redirect()->to(url('user/returns/' . $id))->with($result['ok'] ? 'message_success' : 'message_fail', $result['message']);
    }

    public function supplement(Request $request, int $id): RedirectResponse
    {
        $files = $request->file('evidence', []);
        $result = $this->returns->supplement(
            $this->user(),
            $id,
            (string) $request->input('body', ''),
            is_array($files) ? $files : []
        );

        return redirect()->to(url('user/returns/' . $id))->with($result['ok'] ? 'message_success' : 'message_fail', $result['message']);
    }

    public function file(int $id, string $filename): BinaryFileResponse
    {
        $detail = $this->returns->customerDetail($this->user(), $id);
        $path = $detail ? $this->returns->attachmentPath($id, $filename) : null;
        if ($path === null) {
            abort(404);
        }

        return response()->file($path);
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();
        if (! $user instanceof User) {
            abort(404);
        }

        return $user;
    }
}
