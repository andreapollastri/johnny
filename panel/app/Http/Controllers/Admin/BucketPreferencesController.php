<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Support\PanelSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Settings → Buckets: how the panel lists them.
 */
class BucketPreferencesController extends Controller
{
    public function show(): View
    {
        return view('admin.buckets', ['showDefault' => PanelSettings::showsDefaultBucket()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $show = $request->boolean('show_default');
        PanelSettings::setShowsDefaultBucket($show);
        Audit::action('settings.default-bucket', null, ['shown' => $show]);

        return redirect()->route('bucket-preferences.show')->with('status', $show ? 'The default bucket is listed.' : 'The default bucket is hidden.');
    }
}
