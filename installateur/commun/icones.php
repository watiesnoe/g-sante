<?php
/**
 * Icônes de l'application à partir du logo carré (public/image/logo/logo3.png) :
 *   gsante.png (256 px, Linux) et gsante.ico (16 à 256 px, Windows).
 *
 * Usage : php icones.php <logo.png> <dossier de sortie>
 * Seule l'extension GD est nécessaire (aucun outil externe).
 */
[$_, $source, $sortie] = $argv + [null, null, null];
if (!$source || !$sortie || !is_file($source)) {
    fwrite(STDERR, "Usage : php icones.php <logo.png> <dossier de sortie>\n");
    exit(2);
}
@mkdir($sortie, 0755, true);

$logo = imagecreatefrompng($source);

function redimensionner(GdImage $image, int $taille): string
{
    $copie = imagecreatetruecolor($taille, $taille);
    imagealphablending($copie, false);
    imagesavealpha($copie, true);
    imagefill($copie, 0, 0, imagecolorallocatealpha($copie, 0, 0, 0, 127));
    imagecopyresampled($copie, $image, 0, 0, 0, 0, $taille, $taille, imagesx($image), imagesy($image));
    ob_start();
    imagepng($copie, null, 9);

    return ob_get_clean();
}

file_put_contents("$sortie/gsante.png", redimensionner($logo, 256));

// ICO : en-tête, répertoire, puis images PNG (format accepté depuis Windows Vista)
$tailles = [16, 24, 32, 48, 64, 128, 256];
$images = array_map(fn($t) => redimensionner($logo, $t), $tailles);
$ico = pack('vvv', 0, 1, count($tailles));
$decalage = 6 + 16 * count($tailles);
foreach ($tailles as $i => $t) {
    $ico .= pack('CCCCvvVV', $t % 256, $t % 256, 0, 0, 1, 32, strlen($images[$i]), $decalage);
    $decalage += strlen($images[$i]);
}
file_put_contents("$sortie/gsante.ico", $ico . implode('', $images));

echo "Icônes créées dans $sortie\n";
