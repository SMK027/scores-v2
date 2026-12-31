<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>{{ $title ?? 'Export' }}</title>
<style>
    @page { margin: 18mm 14mm 16mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #111827; }
    h1 { font-size: 16pt; margin: 0 0 2mm; color: #312e81; }
    h2 { font-size: 11pt; margin: 6mm 0 2mm; color: #312e81; }
    .muted { color: #6b7280; }
    .meta { margin: 0 0 4mm; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #eef2ff; color: #312e81; text-align: left; font-weight: bold; }
    th, td { padding: 1.6mm 2mm; border-bottom: 0.3mm solid #e5e7eb; }
    tr:nth-child(even) td { background: #f9fafb; }
    .num { text-align: right; white-space: nowrap; }
    .winner td { font-weight: bold; background: #ecfdf5; }
    .note { margin-top: 4mm; font-size: 8.5pt; }
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #6b7280; }
</style>
</head>
<body>
<footer>Scores — export du {{ $generatedAt->format('d/m/Y à H:i') }}</footer>
@yield('content')
</body>
</html>
