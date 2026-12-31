<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Services\NotificationPreferences;
use Illuminate\Support\Facades\DB;

/**
 * GET / PUT /api/profile/notification-preferences — préférences de notification (appli mobile).
 */
class NotificationPreferencesApiController extends ApiController
{
    private function isStaff(): bool
    {
        return in_array(DB::table('users')->where('id', $this->userId)->value('global_role'), ['superadmin', 'admin', 'moderator'], true);
    }

    public function show()
    {
        $this->requireAuth();
        $this->respond();
    }

    /** Body : { preferences: { categorie: { in_app: bool, push: bool, email: bool } } } (catégories partielles acceptées). */
    public function update()
    {
        $this->requireAuth();
        $body = $this->getJsonBody();
        $preferences = is_array($body['preferences'] ?? null) ? $body['preferences'] : [];
        $visible = NotificationPreferences::visibleCategories($this->isStaff());
        NotificationPreferences::save((int) $this->userId, array_intersect_key($preferences, $visible));
        $this->respond();
    }

    private function respond(): never
    {
        $current = NotificationPreferences::forUser((int) $this->userId);
        $categories = [];
        foreach (NotificationPreferences::visibleCategories($this->isStaff()) as $key => $category) {
            $categories[] = ['key' => $key, 'label' => $category['label'], 'help' => $category['help']] + $current[$key];
        }
        $this->json(['success' => true, 'channels' => NotificationPreferences::CHANNELS, 'categories' => $categories]);
    }
}
