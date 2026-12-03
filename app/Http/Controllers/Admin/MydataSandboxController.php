<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Aade\MydataSandboxReader;
use Illuminate\Http\Request;

final class MydataSandboxController extends Controller
{
    public function __invoke(Request $request, MydataSandboxReader $reader)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $configured = MydataSandboxReader::configured();
        $requested = $request->isMethod('post');
        $result = $requested && $configured ? $reader->fetch() : null;

        return response()->view('workspace.mydata-sandbox', compact('configured', 'requested', 'result'))
            ->header('Cache-Control', 'private, no-store');
    }
}
