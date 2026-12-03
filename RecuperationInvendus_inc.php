<?php
include('connection.php');
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die("Accès incorrect à cette page.");
}

$objet  = isset($_POST['objet']) ? trim($_POST['objet']) : '';
$to     = isset($_POST['to']) ? trim($_POST['to']) : '';
$message = isset($_POST['message']) ? trim($_POST['message']) : '';

if ($objet === '') { die("L'objet du mail est vide."); }
if ($to === '') { die("Aucun destinataire n'a été renseigné."); }
if ($message === '') { die("Le message est vide."); }

require_once __DIR__ . '/variables.php';

// Vérification explicite de la configuration SMTP chargée depuis variables.php
$constantesSMTP = ['SMTP_HOST', 'SMTP_PORT', 'SMTP_USER', 'SMTP_PASS', 'SMTP_FROM', 'SMTP_FROM_NAME'];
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

    // On échappe tout le contenu, puis on réactive uniquement les balises <strong> exactes.
    // Cela permet le gras sans autoriser l'injection d'autres balises HTML ou d'attributs.
    $messageEchappe = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $messageHTML = preg_replace('/&lt;(\/?strong)&gt;/i', '<$1>', $messageEchappe);
    $messageHTML = nl2br($messageHTML, false);

    // Logo intégré dans le corps du mail (CID), et non envoyé comme pièce jointe classique.
    // Placer logo.jpg dans le même dossier que ce script.
    $logoPath = __DIR__ . '/logo.jpg';
    if (!is_file($logoPath) || !is_readable($logoPath)) {
        throw new Exception("Le fichier logo.jpg est introuvable ou illisible dans le dossier du script.");
    }
    $mail->addEmbeddedImage($logoPath, 'logo_slat', 'logomail.png', 'base64', 'image/png');

    $logoHTML = '<div style="margin-top:24px;">'
        . '<img src="cid:logo_slat" alt="Logo SLAT" style="display:block;width:360px;max-width:100%;max-height:200px;height:auto;border:0;">'
        . '</div>';

    $mail->Subject = $objet;
    $mail->WordWrap = 50;
    $mail->isHTML(true);
    $mail->Body = '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;padding:20px;background:#fff;color:#222;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;">'
        . '<div style="max-width:700px;margin:0 auto;">' . $messageHTML . $logoHTML . '</div></body></html>';
    $mail->AltBody = strip_tags($message);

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
    <a href="RecuperationInvendus.php" class="retour">Retour au formulaire</a>
</div>
</body>
</html>
