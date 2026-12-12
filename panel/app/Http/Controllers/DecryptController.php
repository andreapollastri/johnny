<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Decrypt\DecryptObject;
use App\Decrypt\Decryptor;
use App\Models\DecryptedFile;
use App\Services\GarageS3;
use App\Support\Format;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Download an encrypted file in clear: the password is asked once, used by a run after the
 * response, and forgotten. The decrypted copy waits an hour on the panel's disk for its owner.
 */
class DecryptController extends Controller
{
    public function __construct(private GarageS3 $garage) {}

    public function store(Request $request, string $bucket): RedirectResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:1024'],
            'format' => ['required', Rule::in(array_keys(Decryptor::FORMATS))],
            'password' => ['required', 'string', 'max:4096'],
            'cipher' => ['nullable', Rule::in(Decryptor::CIPHERS)],
            'derivation' => ['nullable', Rule::in(array_keys(Decryptor::DERIVATIONS))],
            'iterations' => ['nullable', 'integer', 'min:1', 'max:100000000'],
        ]);

        try {
            $head = $this->garage->headObject($bucket, $validated['key']);
        } catch (\Throwable) {
            return back()->withErrors(['decrypt' => 'The file is not there any more.']);
        }

        if ($head['size'] > DecryptObject::maxBytes()) {
            return back()->withErrors(['decrypt' => 'This file is larger than the '.DecryptObject::describeLimit().' the panel decrypts.']);
        }

        $free = @disk_free_space(storage_path('app/private'));
        if ($free !== false && $free < $head['size'] * 2 + 512 * 1024 ** 2) {
            return back()->withErrors(['decrypt' => 'Not enough free disk space on the server to decrypt '.Format::bytes($head['size']).'.']);
        }

        $file = DecryptedFile::query()->create([
            'user_id' => $request->user()->id,
            'bucket' => $bucket,
            'key' => $validated['key'],
            'format' => $validated['format'],
            'status' => DecryptedFile::RUNNING,
        ]);

        Audit::action('objects.decrypted', $file, ['bucket' => $bucket, 'key' => $validated['key'], 'format' => $validated['format']]);

        // After the response, in this process: nothing of the password leaves memory.
        $job = new DecryptObject($file->id, $validated['password'], array_filter([
            'cipher' => $validated['cipher'] ?? null,
            'derivation' => $validated['derivation'] ?? null,
            'iterations' => $validated['iterations'] ?? null,
        ]));
        app()->terminating(fn () => app()->call($job));

        return redirect()->route('decrypted.show', $file);
    }

    public function show(Request $request, DecryptedFile $file): View|JsonResponse
    {
        $this->own($request, $file);

        if ($request->wantsJson()) {
            return response()->json(['status' => $file->status, 'ready' => $file->isReady(), 'message' => $file->message]);
        }

        return view('decrypted', ['file' => $file]);
    }

    public function download(Request $request, DecryptedFile $file): BinaryFileResponse
    {
        $this->own($request, $file);
        abort_unless($file->isReady(), 404);

        return response()->download($file->path, $file->name, ['Content-Type' => 'application/octet-stream']);
    }

    public function destroy(Request $request, DecryptedFile $file): RedirectResponse
    {
        $this->own($request, $file);
        $bucket = $file->bucket;
        $file->discard();

        return redirect()->route('buckets.show', $bucket)->with('status', 'The decrypted copy was deleted from the server.');
    }

    private function own(Request $request, DecryptedFile $file): void
    {
        abort_unless($file->user_id === $request->user()->id, 404);
    }
}
