<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" type="image/png" href="{{ asset('image/logo/logo.png') }}">
{{-- Ressources locales uniquement : la page s'affiche sans Internet --}}
<link rel="stylesheet" href="{{ asset('admin/css/dashmix.min.css') }}">
<style>
    :root { --bleu: #1c61e7; --bleu-fonce: #0d2e6e; --texte: #1d2733; --gris: #6b7684; --bord: #e2e8f0; --fond: #f8fafc; }
    body { font-family: 'Inter', -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f4f6fa; color: var(--texte); margin: 0; }
    .cadre { max-width: 760px; margin: 40px auto; padding: 0 16px; }
    .carte { background: #fff; border-radius: 16px; box-shadow: 0 10px 30px rgba(13, 46, 110, .08); padding: 32px; }
    .entete { text-align: center; margin-bottom: 24px; }
    .entete img { max-height: 70px; }
    .entete h1 { font-size: 1.6rem; font-weight: 800; margin: 14px 0 4px; }
    .entete p { color: var(--gris); margin: 0; }
    fieldset { border: 1px solid var(--bord); border-radius: 12px; padding: 18px 20px 6px; margin-bottom: 20px; }
    legend { float: none; width: auto; padding: 0 8px; font-size: .875rem; font-weight: 700; color: var(--bleu-fonce); }
    .form-label { font-weight: 600; color: #475569; font-size: .875rem; }
    .form-control, .form-select { border-radius: 10px; padding: 10px 12px; }
    .aide { color: var(--gris); font-size: .875rem; }
    .bouton { width: 100%; border: 0; border-radius: 12px; padding: 14px; font-weight: 700; font-size: .875rem; color: #fff; background: linear-gradient(135deg, var(--bleu), #154cbd); text-decoration: none; display: block; text-align: center; }
    .bouton:hover { color: #fff; box-shadow: 0 10px 25px rgba(28, 97, 231, .3); }
    .bouton:disabled { opacity: .75; cursor: wait; }
    .message { border-radius: 12px; padding: 12px 14px; margin-bottom: 20px; font-size: .875rem; }
    .message.erreur { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
    .message.info { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
    .adresse { font-family: ui-monospace, Consolas, monospace; font-size: 1.25rem; font-weight: 700; background: var(--fond); border: 1px dashed var(--bleu); border-radius: 10px; padding: 10px 14px; display: inline-block; margin: 4px 0; user-select: all; }
</style>
