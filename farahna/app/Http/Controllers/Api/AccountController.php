<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthUserResource;
use App\Services\NotificationPreferences;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function update(Request $request, NotificationPreferences $preferences)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'locale' => ['sometimes', 'in:ar,en'],
            'notification_preferences' => ['sometimes', 'array:email,whatsapp,sms'],
            'notification_preferences.email' => ['required_with:notification_preferences', 'boolean'],
            'notification_preferences.whatsapp' => ['required_with:notification_preferences', 'boolean'],
            'notification_preferences.sms' => ['required_with:notification_preferences', 'boolean'],
        ]);
        if (isset($data['notification_preferences'])) {
            $data['notification_preferences'] = array_replace($preferences->defaults(), [
                'email' => (bool) $data['notification_preferences']['email'],
                'whatsapp' => (bool) $data['notification_preferences']['whatsapp'],
                'sms' => (bool) $data['notification_preferences']['sms'],
            ]);
        }
        $request->user()->update($data);

        return new AuthUserResource($request->user()->fresh());
    }
}
