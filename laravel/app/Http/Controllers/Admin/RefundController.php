<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OrderRefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefundController extends Controller
{
    public function __construct(private readonly OrderRefundService $refunds)
    {
    }

    public function index(): View
    {
        return view('admin.refunds.index', [
            'refunds' => $this->refunds->staffList(),
            'ready' => $this->refunds->tableReady(),
            'admin_header_title' => 'Hoàn tiền COD',
        ]);
    }

    public function show(int $id): View|RedirectResponse
    {
        $detail = $this->refunds->staffDetail($id);
        if ($detail === null) {
            return redirect()->to(url('admin/refunds'))->with('message_fail', 'Không tìm thấy hồ sơ hoàn tiền.');
        }

        return view('admin.refunds.detail', [
            'detail' => $detail,
            'verification' => $this->refunds->verificationForOrder((int) $detail['order_id']),
            'can_confirm' => \App\Support\Admin\AdminPermission::can(auth('admin')->user(), 'order.refund.confirm'),
            'admin_header_title' => 'Hồ sơ hoàn tiền',
        ]);
    }

    public function open(int $returnId): RedirectResponse
    {
        $result = $this->refunds->openFromReturn($returnId);
        if (! $result['ok']) {
            return back()->with('message_fail', $result['message']);
        }

        return redirect()->to(url('admin/refunds/' . (int) $result['id']))->with('message_success', $result['message']);
    }

    public function verify(Request $request, int $orderId): RedirectResponse
    {
        $result = $this->refunds->verifyCod(
            $orderId,
            (string) $request->input('verified_amount', ''),
            (string) $request->input('note', ''),
            $request->file('evidence')
        );

        return back()->with($result['ok'] ? 'message_success' : 'message_fail', $result['message']);
    }

    public function approve(int $id): RedirectResponse
    {
        $result = $this->refunds->approve($id);

        return back()->with($result['ok'] ? 'message_success' : 'message_fail', $result['message']);
    }

    public function confirm(Request $request, int $id): RedirectResponse
    {
        $result = $this->refunds->confirm(
            $id,
            (string) $request->input('refunded_amount', ''),
            (string) $request->input('refund_method', ''),
            (string) $request->input('reference', ''),
            (string) $request->input('note', ''),
            $request->file('evidence')
        );

        return back()->with($result['ok'] ? 'message_success' : 'message_fail', $result['message']);
    }

    public function reject(Request $request, int $id): RedirectResponse
    {
        $result = $this->refunds->reject($id, (string) $request->input('reject_reason', ''));

        return back()->with($result['ok'] ? 'message_success' : 'message_fail', $result['message']);
    }
}
