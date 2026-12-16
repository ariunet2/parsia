<?php

namespace App\Http\Controllers\Crm;

use App\Crm\Administration\OrganizationSettings;
use App\Support\ActivityAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrganizationSettingsController
{
    public function index(OrganizationSettings $settings)
    {
        return view('crm.settings', ['settings' => $settings->get()]);
    }

    public function update(Request $request, OrganizationSettings $settings)
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'currency' => ['required', 'in:toman,rial'],
            'logo' => ['nullable', 'image', 'mimetypes:image/png,image/jpeg,image/webp', 'max:512', 'dimensions:max_width=1200,max_height=1200'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);
        $upload = $request->file('logo');
        $remove = $request->boolean('remove_logo');
        unset($values['logo'], $values['remove_logo']);
        $values['description'] ??= null;

        if ($upload !== null || $remove) {
            $values['logo'] = $upload === null ? null : base64_encode($upload->getContent());
            $values['logo_type'] = $upload?->getMimeType();
        }

        DB::transaction(function () use ($settings, $values): void {
            $settings->save($values);
            ActivityAudit::record('organization.settings_updated', 'OrganizationSettings', 1);
        });

        return back()->with('status', 'تنظیمات مجموعه ذخیره شد.');
    }

    public function logo(Request $request)
    {
        $logo = DB::table('organization_settings')->select('logo', 'logo_type')->where('id', 1)->first();
        abort_unless($logo?->logo, 404);

        $response = response(base64_decode($logo->logo, true), 200, [
            'Content-Type' => $logo->logo_type,
            'Cache-Control' => 'public, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setEtag(hash('sha256', $logo->logo));
        $response->isNotModified($request);

        return $response;
    }
}
