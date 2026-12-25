@include('errors.error', ['code' => 500, 'title' => 'Erreur serveur', 'message' => $exception->getMessage() ?: 'Erreur serveur'])
