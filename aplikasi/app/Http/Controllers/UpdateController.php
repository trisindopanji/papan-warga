<?php

namespace App\Http\Controllers;

use App\Support\ReleaseCheck;
use App\Support\StaffAccess;
use Illuminate\Http\Request;

class UpdateController extends Controller
{
    public function index(Request $r)
    {
        StaffAccess::community($r->user(), 'settings');

        return $this->page(null);
    }

    public function check(Request $r)
    {
        StaffAccess::community($r->user(), 'settings');
        $d = $r->validate(['preview' => ['nullable', 'boolean']]);

        return $this->page(ReleaseCheck::check((bool) ($d['preview'] ?? false)));
    }

    private function page(?array $result)
    {
        return response()->view('updates.index', ['version' => config('papan-warga.version'), 'result' => $result, 'releases' => ReleaseCheck::PAGE])->header('Cache-Control', 'private, no-store');
    }
}
