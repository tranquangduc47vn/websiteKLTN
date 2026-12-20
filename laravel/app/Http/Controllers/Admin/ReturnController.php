<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\OrderReturnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReturnController extends Controller
{
    public function __construct(private readonly OrderReturnService $returns)
    {
    }

    public function index(): View
    {
        return view('admin.returns.index', [
            'returns' => $this->returns->staffList(),
            'ready' => $this->returns->tableReady(),
            'admin_header_title' => 'Yêu cầu trả hàng',
        ]);
    }

    public function show(int $id): View|RedirectResponse
    {
        $detail = $this->returns->staffDetail($id);
        if ($detail === null) {
            return redirect()->to(url('admin/returns'))->with('message_fail', 'Không tìm thấy yêu cầu trả hàng.');
        }

        return view('admin.returns.detail', [
            'detail' => $detail,
            'admin_header_title' => 'Chi tiết yêu cầu trả hàng',
        ]);
    }

    public function transition(Request $request, int $id): RedirectResponse
    {
        $received = [];
        foreach ((array) $request->input('received', []) as $itemId => $qty) {
            $received[(int) $itemId] = (int) $qty;
        }
        $inspected = [];
        foreach ((array) $request->input('inspected', []) as $itemId => $qty) {
            $inspected[(int) $itemId] = (int) $qty;
        }

        $result = $this->returns->transition(
            $id,
            (string) $request->input('status', ''),
            (string) $request->input('note', ''),
            (string) $request->input('reject_reason', ''),
            $received,
            $inspected
        );

        return redirect()->to(url('admin/returns/' . $id))->with($result['ok'] ? 'message_success' : 'message_fail', $result['message']);
    }

    public function file(int $id, string $filename): BinaryFileResponse
    {
        $path = $this->returns->staffDetail($id) ? $this->returns->attachmentPath($id, $filename) : null;
        if ($path === null) {
            abort(404);
        }

        return response()->file($path);
    }
}
