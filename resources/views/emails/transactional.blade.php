<!doctype html>
<html lang="es"><head><meta charset="utf-8"></head>
<body style="font-family:Arial,sans-serif;background:#f4f7f6;color:#263833;padding:24px">
<main style="max-width:560px;margin:auto;background:white;border:1px solid #dfe7e4;border-radius:14px;padding:30px">
    <h2 style="color:#17685e">{{ config('app.name') }}</h2>
    <h1 style="font-size:22px">{{ $titulo }}</h1>
    <p style="line-height:1.7;white-space:pre-line">{{ $mensaje }}</p>
    @if(!empty($url))
        <p style="margin:26px 0"><a href="{{ $url }}" style="background:#17685e;color:white;padding:13px 19px;border-radius:8px;text-decoration:none">{{ $accion ?? 'Ver detalle' }}</a></p>
        <p style="font-size:12px;overflow-wrap:anywhere">También podés abrir este enlace: {{ $url }}</p>
    @endif
    <p style="font-size:12px;color:#697871">Este aviso corresponde a tu comunidad. Si no lo esperabas, contactá a su administración.</p>
</main></body></html>
