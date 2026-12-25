<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Enregistrement sécurisé des avatars.
 *
 * Le type est déterminé à partir du contenu réel du fichier (jamais du type MIME ou du nom
 * envoyés par le client) et l'extension est imposée par le serveur.
 */
class AvatarStorage
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** Types d'image acceptés => extension imposée. */
    private const TYPES = [
        IMAGETYPE_JPEG => ['image/jpeg', 'jpg'],
        IMAGETYPE_PNG => ['image/png', 'png'],
        IMAGETYPE_GIF => ['image/gif', 'gif'],
        IMAGETYPE_WEBP => ['image/webp', 'webp'],
    ];

    /**
     * @return array{path: string|null, error: string|null} Chemin public (/uploads/...) ou message d'erreur
     */
    public function store(UploadedFile $file, int $userId): array
    {
        if (! $file->isValid()) {
            return ['path' => null, 'error' => 'Erreur lors du téléchargement de l\'avatar.'];
        }

        if ($file->getSize() > self::MAX_BYTES) {
            return ['path' => null, 'error' => 'L\'image ne doit pas dépasser 5 Mo.'];
        }

        $realPath = $file->getRealPath();
        $info = $realPath ? @getimagesize($realPath) : false;
        $type = $info[2] ?? null;
        $detectedMime = $realPath ? (new \finfo(FILEINFO_MIME_TYPE))->file($realPath) : null;

        if ($type === null || ! isset(self::TYPES[$type]) || $detectedMime !== self::TYPES[$type][0]) {
            return ['path' => null, 'error' => 'Le format d\'image n\'est pas supporté (JPG, PNG, GIF, WebP).'];
        }

        $directory = public_path('uploads');
        if (! is_dir($directory) && ! @mkdir($directory, 0775, true)) {
            return ['path' => null, 'error' => 'Erreur lors du téléchargement de l\'avatar.'];
        }

        $filename = 'avatar_'.$userId.'_'.Str::random(24).'.'.self::TYPES[$type][1];

        try {
            $file->move($directory, $filename);
        } catch (\Throwable) {
            return ['path' => null, 'error' => 'Erreur lors du téléchargement de l\'avatar.'];
        }
        @chmod($directory.'/'.$filename, 0644);

        return ['path' => '/uploads/'.$filename, 'error' => null];
    }

    /**
     * Supprime un ancien avatar stocké localement (ignore les URL externes).
     */
    public function delete(?string $publicPath): void
    {
        if ($publicPath && preg_match('#^/uploads/avatar_[A-Za-z0-9_]+\.(jpg|png|gif|webp)$#', $publicPath)) {
            @unlink(public_path(ltrim($publicPath, '/')));
        }
    }
}
