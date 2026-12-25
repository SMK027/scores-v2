<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Accès interdit</title>
    <style>
        body{font-family:sans-serif;display:flex;justify-content:center;align-items:center;min-height:100vh;background:#1a1a2e;color:#e0e0e0;margin:0;}
        .box{background:#16213e;padding:2rem;border-radius:12px;max-width:500px;text-align:center;border:1px solid #e94560;}
        h1{color:#e94560;margin-top:0;}p{line-height:1.6;}
    </style>
</head>
<body>
    <div class="box">
        <h1>🚫 Accès interdit</h1>
        <p>Votre adresse IP est bannie du site.</p>
        <p><strong>Raison :</strong> {{ $ban['reason'] }}</p>
        <p><strong>Durée :</strong> {{ $ban['expires_at'] ? 'jusqu\'au ' . date('d/m/Y à H:i', strtotime($ban['expires_at'])) : 'permanent' }}</p>
    </div>
</body>
</html>
