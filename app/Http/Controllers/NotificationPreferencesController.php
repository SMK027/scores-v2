<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PushDeviceToken;
use App\Models\User;
use App\Services\NotificationPreferences;
use App\Support\SpaceAccess;

/**
 * Préférences de notification du compte connecté (catégorie × canal).
 */
class NotificationPreferencesController extends Controller
{
    public function edit()
    {
        $this->requireAuth();
        $userId = (int) $this->getCurrentUserId();
        $user = (new User())->findRow($userId);

        return $this->render('profile/notifications', [
            'title'       => 'Notifications',
            'categories'  => NotificationPreferences::visibleCategories(SpaceAccess::isGlobalStaff()),
            'preferences' => NotificationPreferences::forUser($userId),
            'channels'    => NotificationPreferences::CHANNELS,
            'deviceCount' => count((new PushDeviceToken())->findTokensByUser($userId)),
            'emailUnverified' => $user && (int) ($user['email_verification_required'] ?? 0) === 1 && empty($user['email_verified_at']),
        ]);
    }

    public function update()
    {
        $this->requireAuth();
        $posted = $this->request()->post('prefs');
        $posted = is_array($posted) ? $posted : [];

        // Case décochée = absente du formulaire : chaque catégorie affichée est enregistrée en entier.
        $choices = [];
        foreach (array_keys(NotificationPreferences::visibleCategories(SpaceAccess::isGlobalStaff())) as $key) {
            foreach (array_keys(NotificationPreferences::CHANNELS) as $channel) {
                $choices[$key][$channel] = !empty($posted[$key][$channel]);
            }
        }
        NotificationPreferences::save((int) $this->getCurrentUserId(), $choices);

        $this->setFlash('success', 'Préférences de notification enregistrées.');
        $this->redirect('/profile/notifications');
    }
}
