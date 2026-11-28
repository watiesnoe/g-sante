<?php
/*
 * Assemble tous les guides Markdown en un seul document HTML (page de garde,
 * sommaire cliquable, un chapitre par page), à imprimer en PDF par generer-pdf.sh.
 * Usage : php guide-complet.php sortie.html
 */
require __DIR__ . '/../../vendor/autoload.php';

use League\CommonMark\GithubFlavoredMarkdownConverter;

$out = $argv[1] ?? 'guide-complet.html';
$c = new GithubFlavoredMarkdownConverter(['html_input' => 'escape']);

// Guides du personnel, puis l'installation (technique) en annexe
$fichiers = glob(__DIR__ . '/[0-9][0-9]-*.md');
sort($fichiers);
usort($fichiers, fn($a, $b) => (str_starts_with(basename($a), '10-') <=> str_starts_with(basename($b), '10-')) ?: strcmp($a, $b));

$sommaire = '';
$chapitres = '';
foreach ($fichiers as $f) {
    $num = substr(basename($f), 0, 2);
    $md = file_get_contents($f);
    preg_match('/^#\s+(.+)$/m', $md, $m);
    $titre = trim($m[1] ?? basename($f, '.md'));
    $annexe = $num === '10';
    if ($annexe) {
        $titre = 'Annexe — ' . preg_replace('/^\d+\s*—\s*/u', '', $titre);
    }
    $md = preg_replace('/^#\s+.+$/m', '', $md, 1);

    $html = (string) $c->convert($md);
    // Liens entre guides : vers le chapitre dans ce même document
    $html = preg_replace('/href="(\d\d)-[a-z-]+\.md(#[^"]*)?"/', 'href="#ch-$1"', $html);

    $sommaire .= '<li' . ($annexe ? ' class="annexe"' : '') . '><a href="#ch-' . $num . '">' . htmlspecialchars($titre) . '</a></li>';
    $chapitres .= '<section class="chapitre" id="ch-' . $num . '"><h1>' . htmlspecialchars($titre) . '</h1>' . $html . '</section>';
}

// « À savoir avant de lire » du sommaire des guides
$readme = file_get_contents(__DIR__ . '/README.md');
$avant = preg_match('/## À savoir avant de lire\s*(.+?)(\n## |\nPour les imprimer|\z)/su', $readme, $m) ? (string) $c->convert($m[1]) : '';

$date = date('d/m/Y');
$css = <<<CSS
@page { size: A4; margin: 16mm 15mm 18mm; }
body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10.5pt; line-height: 1.45; color: #1a1a1a; margin: 0; }
.garde { height: 255mm; display: flex; flex-direction: column; justify-content: center; text-align: center; break-after: page; }
.garde .marque { font-size: 42pt; font-weight: 800; color: #0b5d8f; letter-spacing: 2px; }
.garde .titre { font-size: 22pt; margin-top: 10px; }
.garde .sous { font-size: 12pt; color: #555; margin-top: 18px; }
.garde .bande { height: 6px; width: 120px; background: #0b5d8f; margin: 26px auto; border-radius: 3px; }
.garde .date { margin-top: 60px; font-size: 10pt; color: #777; }
.sommaire { break-after: page; }
.sommaire h1, .chapitre h1 { font-size: 19pt; color: #0b5d8f; border-bottom: 3px solid #0b5d8f; padding-bottom: 6px; margin-top: 0; }
.sommaire ol { font-size: 12pt; line-height: 2; padding-left: 0; list-style: none; }
.sommaire li.annexe { margin-top: 8px; border-top: 1px solid #ddd; padding-top: 4px; }
.chapitre { break-before: page; }
h2 { font-size: 14pt; color: #0b5d8f; margin-top: 20px; break-after: avoid; }
h3 { font-size: 11.5pt; margin-top: 14px; break-after: avoid; }
table { border-collapse: collapse; width: 100%; margin: 8px 0; font-size: 9.5pt; break-inside: avoid; }
th, td { border: 1px solid #bbb; padding: 5px 7px; text-align: left; vertical-align: top; }
th { background: #e8f1f7; }
code { background: #f2f2f2; padding: 1px 4px; border-radius: 3px; font-size: 9pt; }
pre { background: #f4f4f4; border-left: 3px solid #0b5d8f; padding: 8px 10px; font-size: 8.5pt; white-space: pre-wrap; break-inside: avoid; }
pre code { background: none; padding: 0; }
blockquote { border-left: 4px solid #d9822b; background: #fdf3e8; margin: 10px 0; padding: 6px 12px; }
li { margin: 2px 0; }
a { color: #0b5d8f; text-decoration: none; }
CSS;

$html = <<<HTML
<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>G-SANTÉ — Guide de l'utilisateur</title><style>$css</style></head><body>
<div class="garde">
  <div class="marque">G-SANTÉ</div>
  <div class="bande"></div>
  <div class="titre">Guide de l'utilisateur</div>
  <div class="sous">Plateforme de gestion sanitaire<br>Documentation de tous les postes de travail</div>
  <div class="date">Version du $date</div>
</div>
<div class="sommaire">
  <h1>Sommaire</h1>
  <ol>$sommaire</ol>
  <h2>À savoir avant de lire</h2>
  $avant
</div>
$chapitres
</body></html>
HTML;

file_put_contents($out, $html);
