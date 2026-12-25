@include('errors.error', ['code' => 419, 'title' => 'Session expirée', 'message' => $exception->getMessage() ?: 'Session expirée'])
