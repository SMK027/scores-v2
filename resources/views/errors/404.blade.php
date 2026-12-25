@include('errors.error', ['code' => 404, 'title' => 'Page introuvable', 'message' => $exception->getMessage() ?: 'Page introuvable'])
