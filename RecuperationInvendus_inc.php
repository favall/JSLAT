<?php
include('connection.php');
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Accès incorrect à cette page.");
}

$objet = isset($_POST['objet']) ? trim($_POST['objet']) : '';
$to = isset($_POST['to']) ? trim($_POST['to']) : '';
$message = isset($_POST['message']) ? trim($_POST['message']) : '';

if ($objet === '') { die("L'objet du mail est vide."); }
if ($to === '') { die("Aucun destinataire n'a été renseigné."); }
if ($message === '') { die("Le message est vide."); }

require_once __DIR__ . '/variables.php';

// Vérification explicite de la configuration SMTP chargée depuis variables.php.
$constantesSMTP = array('SMTP_HOST', 'SMTP_PORT', 'SMTP_USER', 'SMTP_PASS', 'SMTP_FROM', 'SMTP_FROM_NAME');
foreach ($constantesSMTP as $constanteSMTP) {
    if (!defined($constanteSMTP) || trim((string) constant($constanteSMTP)) === '') {
        die("Configuration SMTP absente ou vide dans variables.php : " . $constanteSMTP);
    }
}
if (!filter_var(SMTP_FROM, FILTER_VALIDATE_EMAIL)) {
    die("Adresse d'expéditeur invalide dans variables.php (SMTP_FROM) : " . htmlspecialchars((string) SMTP_FROM, ENT_QUOTES, 'UTF-8'));
}

require_once __DIR__ . '/inc/PHPMailer/src/Exception.php';
require_once __DIR__ . '/inc/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/inc/PHPMailer/src/SMTP.php';

/**
 * Nettoie les styles inline en ne conservant que les propriétés utiles aux emails.
 * Les URL CSS et constructions potentiellement actives sont systématiquement écartées.
 */
function nettoyerStyleEmail($style)
{
    $proprietesAutorisees = array(
        'color', 'background-color', 'font-family', 'font-size', 'font-weight',
        'font-style', 'text-decoration', 'text-align', 'line-height',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'border', 'border-width', 'border-style', 'border-color',
        'width', 'height', 'max-width', 'vertical-align'
    );
    $resultat = array();
    $declarations = explode(';', (string) $style);

    foreach ($declarations as $declaration) {
        $parts = explode(':', $declaration, 2);
        if (count($parts) !== 2) { continue; }
        $propriete = strtolower(trim($parts[0]));
        $valeur = trim($parts[1]);
        if (!in_array($propriete, $proprietesAutorisees, true) || $valeur === '') { continue; }
        if (preg_match('/url\s*\(|expression|javascript|behavior|@import|[<>{}]/i', $valeur)) { continue; }
        if (preg_match('/[\x00-\x1F]/', $valeur)) { continue; }
        $resultat[] = $propriete . ': ' . $valeur;
    }

    return implode('; ', $resultat);
}

/**
 * Vérifie et transforme une source d'image en image embarquée (CID).
 * Le logo local et les images importées depuis l'ordinateur sont intégrés au mail.
 */
function transformerSourceImageEmail($src, $mail, &$compteurImages, &$tailleTotaleImages, $logoPath)
{
    static $logoAjoute = false;
    $src = trim((string) $src);

    if ($src === 'logo.jpg' || $src === './logo.jpg') {
        if (!is_file($logoPath) || !is_readable($logoPath)) {
            throw new Exception("Le fichier logo.jpg est introuvable ou illisible dans le dossier du script.");
        }
        if (!$logoAjoute) {
            $infosLogo = @getimagesize($logoPath);
            if ($infosLogo === false || empty($infosLogo['mime'])) {
                throw new Exception("Le fichier logo.jpg n'est pas une image valide.");
            }
            $extensionsLogo = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif');
            $extensionLogo = isset($extensionsLogo[$infosLogo['mime']]) ? $extensionsLogo[$infosLogo['mime']] : 'img';
            $mail->addEmbeddedImage($logoPath, 'logo_slat', 'logo_slat.' . $extensionLogo, 'base64', $infosLogo['mime']);
            $logoAjoute = true;
        }
        return 'cid:logo_slat';
    }

    if (preg_match('/^data:(image\/(?:jpeg|png|gif));base64,([A-Za-z0-9+\/=\r\n]+)$/i', $src, $matches)) {
        $base64 = preg_replace('/\s+/', '', $matches[2]);
        $binary = base64_decode($base64, true);
        if ($binary === false || strlen($binary) === 0) {
            return false;
        }
        if (strlen($binary) > 2 * 1024 * 1024) {
            throw new Exception("Une image insérée dépasse la limite autorisée de 2 Mo.");
        }
        $tailleTotaleImages += strlen($binary);
        if ($tailleTotaleImages > 4 * 1024 * 1024) {
            throw new Exception("Le poids total des images insérées dépasse la limite autorisée de 4 Mo.");
        }
        if (!function_exists('getimagesizefromstring')) {
            throw new Exception("La fonction de validation des images est indisponible sur ce serveur.");
        }
        $infosImage = @getimagesizefromstring($binary);
        if ($infosImage === false || empty($infosImage['mime']) || !in_array($infosImage['mime'], array('image/jpeg', 'image/png', 'image/gif'), true)) {
            return false;
        }

        $extensions = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif');
        $compteurImages++;
        $cid = 'image_' . $compteurImages . '_' . substr(md5($binary), 0, 8);
        $nomFichier = 'image_' . $compteurImages . '.' . $extensions[$infosImage['mime']];
        $mail->addStringEmbeddedImage($binary, $cid, $nomFichier, 'base64', $infosImage['mime']);
        return 'cid:' . $cid;
    }

    // Les images distantes HTTP(S) restent possibles ; les autres schémas sont refusés.
    if (preg_match('/^https?:\/\//i', $src)) {
        return $src;
    }

    return false;
}

function traiterImageEmail($node, $mail, &$compteurImages, &$tailleTotaleImages, $logoPath)
{
    if (!$node->hasAttribute('src')) { return false; }
    $nouvelleSource = transformerSourceImageEmail($node->getAttribute('src'), $mail, $compteurImages, $tailleTotaleImages, $logoPath);
    if ($nouvelleSource === false) { return false; }
    $node->setAttribute('src', $nouvelleSource);
    return true;
}

/** Nettoyage récursif de l'arbre HTML soumis par l'éditeur. */
function nettoyerNoeudsEmail($parent, $mail, &$compteurImages, &$tailleTotaleImages, $logoPath)
{
    $balisesAutorisees = array(
        'p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike',
        'ul', 'ol', 'li', 'blockquote', 'h1', 'h2', 'h3', 'a', 'img', 'span', 'hr',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'
    );
    $balisesDangereuses = array('script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form', 'input', 'button', 'video', 'audio', 'source');

    $enfant = $parent->firstChild;
    while ($enfant) {
        $suivant = $enfant->nextSibling;

        if ($enfant->nodeType === XML_ELEMENT_NODE) {
            $tag = strtolower($enfant->nodeName);

            if (in_array($tag, $balisesDangereuses, true)) {
                $parent->removeChild($enfant);
                $enfant = $suivant;
                continue;
            }

            if (!in_array($tag, $balisesAutorisees, true)) {
                // On conserve le texte/contenu d'une balise de présentation non autorisée.
                while ($enfant->firstChild) {
                    $parent->insertBefore($enfant->firstChild, $enfant);
                }
                $parent->removeChild($enfant);
                $enfant = $suivant;
                continue;
            }

            // Liste blanche stricte des attributs HTML.
            $attributsAutorises = array('style');
            if ($tag === 'a') { $attributsAutorises = array('style', 'href', 'title', 'target'); }
            if ($tag === 'img') { $attributsAutorises = array('style', 'src', 'alt', 'title', 'width', 'height'); }
            if ($tag === 'table') { $attributsAutorises = array('style', 'border', 'cellpadding', 'cellspacing', 'width'); }
            if ($tag === 'td' || $tag === 'th') { $attributsAutorises = array('style', 'colspan', 'rowspan', 'width'); }

            $attributsASupprimer = array();
            if ($enfant->hasAttributes()) {
                foreach ($enfant->attributes as $attribut) {
                    $nom = strtolower($attribut->nodeName);
                    if (!in_array($nom, $attributsAutorises, true)) {
                        $attributsASupprimer[] = $nom;
                    }
                }
            }
            foreach ($attributsASupprimer as $nom) {
                $enfant->removeAttribute($nom);
            }

            if ($enfant->hasAttribute('style')) {
                $style = nettoyerStyleEmail($enfant->getAttribute('style'));
                if ($style === '') { $enfant->removeAttribute('style'); }
                else { $enfant->setAttribute('style', $style); }
            }

            if ($tag === 'a' && $enfant->hasAttribute('href')) {
                $href = trim($enfant->getAttribute('href'));
                if (!preg_match('/^(https?:\/\/|mailto:|tel:|#)/i', $href)) {
                    $enfant->removeAttribute('href');
                } else {
                    $enfant->setAttribute('target', '_blank');
                }
            }

            if ($tag === 'img') {
                if (!$enfant->hasAttribute('src') || !traiterImageEmail($enfant, $mail, $compteurImages, $tailleTotaleImages, $logoPath)) {
                    $parent->removeChild($enfant);
                    $enfant = $suivant;
                    continue;
                }
                foreach (array('width', 'height') as $dimension) {
                    if ($enfant->hasAttribute($dimension)) {
                        $valeur = $enfant->getAttribute($dimension);
                        if (!preg_match('/^\d{1,4}$/', $valeur)) { $enfant->removeAttribute($dimension); }
                    }
                }
            }

            nettoyerNoeudsEmail($enfant, $mail, $compteurImages, $tailleTotaleImages, $logoPath);
        }

        $enfant = $suivant;
    }
}

/**
 * Nettoyage de repli quand l'extension DOM n'est pas activée sur l'hébergement.
 * Les balises et attributs sont reconstruits à partir de listes blanches.
 */
function nettoyerMessageHTMLSansDOM($html, $mail, $logoPath, &$compteurImages)
{
    $tailleTotaleImages = 0;
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    $html = preg_replace('#<(script|style|iframe|object|embed|svg|math|form|input|button|video|audio|source)\\b[^>]*>.*?</\\1\\s*>#is', '', $html);
    $html = preg_replace('#<(script|style|iframe|object|embed|svg|math|form|input|button|video|audio|source)\\b[^>]*/?>#i', '', $html);

    $balisesAutorisees = '<p><div><br><strong><b><em><i><u><s><strike><ul><ol><li><blockquote><h1><h2><h3><a><img><span><hr><table><thead><tbody><tfoot><tr><td><th>';
    $html = strip_tags($html, $balisesAutorisees);

    $html = preg_replace_callback('/<([a-z][a-z0-9]*)\\b([^>]*)>/i', function ($matches) use ($mail, $logoPath, &$compteurImages, &$tailleTotaleImages) {
        $tag = strtolower($matches[1]);
        $attributsBruts = $matches[2];
        $attributs = array();
        $autorises = array('style');
        if ($tag === 'a') { $autorises = array('style', 'href', 'title', 'target'); }
        if ($tag === 'img') { $autorises = array('style', 'src', 'alt', 'title', 'width', 'height'); }
        if ($tag === 'table') { $autorises = array('style', 'border', 'cellpadding', 'cellspacing', 'width'); }
        if ($tag === 'td' || $tag === 'th') { $autorises = array('style', 'colspan', 'rowspan', 'width'); }

        preg_match_all('/([a-zA-Z_:][a-zA-Z0-9:._-]*)\\s*=\\s*(?:"([^"]*)"|\'([^\']*)\'|([^\\s"\'`=<>]+))/s', $attributsBruts, $trouves, PREG_SET_ORDER);
        foreach ($trouves as $attribut) {
            $nom = strtolower($attribut[1]);
            if (!in_array($nom, $autorises, true)) { continue; }
            if (isset($attribut[2]) && $attribut[2] !== '') { $valeur = $attribut[2]; }
            elseif (isset($attribut[3]) && $attribut[3] !== '') { $valeur = $attribut[3]; }
            else { $valeur = isset($attribut[4]) ? $attribut[4] : ''; }
            $valeur = html_entity_decode($valeur, ENT_QUOTES, 'UTF-8');

            if ($nom === 'style') {
                $valeur = nettoyerStyleEmail($valeur);
                if ($valeur === '') { continue; }
            }
            if ($tag === 'a' && $nom === 'href') {
                if (!preg_match('/^(https?:\\/\\/|mailto:|tel:|#)/i', trim($valeur))) { continue; }
            }
            if ($tag === 'img' && $nom === 'src') {
                $valeur = transformerSourceImageEmail($valeur, $mail, $compteurImages, $tailleTotaleImages, $logoPath);
                if ($valeur === false) { return ''; }
            }
            if (($nom === 'width' || $nom === 'height' || $nom === 'border' || $nom === 'cellpadding' || $nom === 'cellspacing' || $nom === 'colspan' || $nom === 'rowspan') && !preg_match('/^\\d{1,4}$/', $valeur)) {
                continue;
            }
            $attributs[$nom] = $valeur;
        }

        if ($tag === 'img' && !isset($attributs['src'])) { return ''; }
        if ($tag === 'a' && isset($attributs['href'])) { $attributs['target'] = '_blank'; }

        $sortie = '<' . $tag;
        foreach ($attributs as $nom => $valeur) {
            $sortie .= ' ' . $nom . '="' . htmlspecialchars($valeur, ENT_QUOTES, 'UTF-8') . '"';
        }
        return $sortie . '>';
    }, $html);

    return $html;
}

/** Retourne uniquement le HTML situé à l'intérieur du conteneur racine. */
function nettoyerMessageHTML($html, $mail, $logoPath, &$compteurImages)
{
    if (!class_exists('DOMDocument')) {
        return nettoyerMessageHTMLSansDOM($html, $mail, $logoPath, $compteurImages);
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    $ancienneGestionErreurs = libxml_use_internal_errors(true);
    $source = '<?xml encoding="UTF-8"><html><body><div id="message-root">' . $html . '</div></body></html>';
    $charge = $document->loadHTML($source, defined('LIBXML_NONET') ? LIBXML_NONET : 0);
    libxml_clear_errors();
    libxml_use_internal_errors($ancienneGestionErreurs);

    if (!$charge) {
        throw new Exception("Impossible de traiter le contenu HTML du message.");
    }

    $conteneurs = $document->getElementsByTagName('div');
    $racine = null;
    foreach ($conteneurs as $conteneur) {
        if ($conteneur->getAttribute('id') === 'message-root') {
            $racine = $conteneur;
            break;
        }
    }
    if (!$racine) {
        throw new Exception("Le contenu du message est invalide.");
    }

    $tailleTotaleImages = 0;
    nettoyerNoeudsEmail($racine, $mail, $compteurImages, $tailleTotaleImages, $logoPath);

    $resultat = '';
    foreach ($racine->childNodes as $enfant) {
        $resultat .= $document->saveHTML($enfant);
    }
    return $resultat;
}

$mail = new PHPMailer(true);
try {
    $mail->isSMTP();
    $mail->Host = SMTP_HOST;
    $mail->Port = SMTP_PORT;
    $mail->SMTPAuth = true;
    $mail->CharSet = 'UTF-8';
    if ($mail->SMTPAuth) {
        $mail->SMTPSecure = 'tls';
        $mail->Username = SMTP_USER;
        $mail->Password = SMTP_PASS;
    }

    $mail->setFrom(SMTP_FROM, SMTP_FROM_NAME);

    $destinataires = preg_split('/[;,]+/', $to);
    $nbDestinataires = 0;
    foreach ($destinataires as $adresse) {
        $adresse = trim($adresse);
        if ($adresse !== '' && filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            $mail->addBCC($adresse);
            $nbDestinataires++;
        }
    }
    if ($nbDestinataires === 0) {
        throw new Exception("Aucune adresse email valide n'a été trouvée.");
    }

    $compteurImages = 0;
    $logoPath = __DIR__ . '/logo.jpg';
    $messageHTML = nettoyerMessageHTML($message, $mail, $logoPath, $compteurImages);
    if (trim(strip_tags($messageHTML)) === '' && stripos($messageHTML, '<img') === false) {
        throw new Exception("Le message ne contient aucun texte ni image.");
    }

    $mail->Subject = $objet;
    $mail->WordWrap = 50;
    $mail->isHTML(true);
    $mail->Body = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;padding:20px;background:#fff;color:#222;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;">'
        . '<div style="max-width:700px;margin:0 auto;">' . $messageHTML . '</div></body></html>';

    // Version texte pour les logiciels de messagerie qui n'affichent pas le HTML.
    $texteAlternatif = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/i', "\n", $messageHTML);
    $texteAlternatif = html_entity_decode(strip_tags($texteAlternatif), ENT_QUOTES, 'UTF-8');
    $texteAlternatif = preg_replace("/\n{3,}/", "\n\n", $texteAlternatif);
    $mail->AltBody = trim($texteAlternatif);

    $mail->send();
    $message_resultat = "Message bien envoyé à " . $nbDestinataires . " destinataire(s) en copie cachée.";
} catch (Exception $e) {
    $detail = isset($mail) && $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
    $message_resultat = "Erreur lors de l'envoi : " . $detail;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Envoi des dates de récupération</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 30px 0; background: #f2f2f2; color: #222; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; font-size: 17px; line-height: 1.5; }
        .page { width: 100%; max-width: 900px; margin: 20px auto; padding: 30px; background: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,.10); }
        h1 { margin: 0 0 30px; font-size: 25px; }
        .resultat { padding: 20px; border: 1px solid #ccc; border-radius: 7px; background: #f5f5f5; font-size: 18px; }
        .retour { display: block; margin-top: 25px; padding: 14px 20px; border-radius: 7px; background: #337ab7; color: #fff; text-align: center; text-decoration: none; font-size: 18px; }
        @media (max-width: 699px) { body { padding: 0; background: #fff; } .page { margin: 0; padding: 18px 14px 30px; border-radius: 0; box-shadow: none; } }
    </style>
</head>
<body>
<div class="page">
    <h1>Envoi des dates de récupération</h1>
    <div class="resultat"><?php echo htmlspecialchars($message_resultat, ENT_QUOTES, 'UTF-8'); ?></div>
    <a href="RecuperationInvendus_new.php" class="retour">Retour au formulaire</a>
</div>
</body>
</html>
