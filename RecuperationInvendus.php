<?php
require_once('inc/phpqrcode/qrlib.php');
include('variables.php');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/inc/PHPMailer/src/Exception.php';
require_once __DIR__ . '/inc/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/inc/PHPMailer/src/SMTP.php';

include('connection.php');
require_once 'inc/functions.php';

date_default_timezone_set('Europe/Paris');
setlocale(LC_TIME, 'fr_FR.utf8','fra');

$sqlmail = "SELECT DISTINCT `emailPerso`
            FROM `VenteSLAT`
            WHERE `Statut` LIKE 'Non vendu'
              AND `Origine` NOT LIKE 'FrancoisDesAlpes'";

$resultmail = mysqli_query($bdd, $sqlmail);
if (!$resultmail) {
    die("Erreur SQL VenteSLAT : " . mysqli_error($bdd));
}

$emails = [];
while ($rowmail = mysqli_fetch_assoc($resultmail)) {
    $adresse = trim((string) $rowmail['emailPerso']);
    if ($adresse !== '' && filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
        $emails[] = $adresse;
    }
}
$emails = array_values(array_unique($emails));
$mail = implode(';', $emails);
mysqli_close($bdd);

$objet_defaut = 'Matériel Invendu - Journées SLAT - Dates de récupération';
$message_defaut = "Bonjour,\n\n"
    . "Merci d'avoir participé aux Journées SLAT en déposant votre matériel à la vente.\n\n"
    . "Malheureusement, une partie ou la totalité de vos articles n'a pas trouvé preneur. Nous vous invitons donc à venir récupérer vos invendus à l'Espace CSE, situé au 22 chemin de Garric à Toulouse.\n"
    . "Nous vous accueillerons aux dates suivantes : " . $date_retour . "\n"
    . "Nous espérons que cette opération vous a apporté satisfaction et nous vous remercions pour votre confiance.\n"
    . "Au plaisir de vous retrouver prochainement lors de nos activités et événements.\n"
    . "Bien cordialement,\n\n"
    . "L’Équipe du SLAT\n"
    . "Secrétariat SLAT\n"
    . "05 25 63 12 20\n"
    . "31 chemin de Garric\n"
    . "31200 Toulouse";
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Récupération du matériel invendu</title>
    <style>
        * { box-sizing: border-box; }
        html { font-size: 16px; }
        body { margin: 0; padding: 0; background: #f2f2f2; color: #222; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; font-size: 17px; line-height: 1.5; }
        .page { width: 100%; max-width: 900px; margin: 0 auto; padding: 30px; }
        h1 { margin: 0 0 30px; font-size: 25px; line-height: 1.2; font-weight: 600; }
        .form-group { margin-bottom: 24px; }
        label { display: block; margin-bottom: 8px; font-size: 17px; font-weight: 600; }
        input, textarea { display: block; width: 100%; border: 1px solid #aaa; border-radius: 6px; background: #fff; color: #222; font: inherit; padding: 13px 14px; }
        input { height: 52px; }
        textarea { min-height: 520px; resize: vertical; }
        input:focus, textarea:focus { outline: none; border-color: #337ab7; box-shadow: 0 0 0 2px rgba(51,122,183,.15); }
        button { display: block; width: 100%; min-height: 58px; padding: 12px 20px; border: 0; border-radius: 6px; background: #337ab7; color: #fff; font: inherit; font-size: 19px; font-weight: 600; cursor: pointer; }
        button:active { background: #286090; }
        .info { margin: -15px 0 24px; color: #555; font-size: 15px; }
        @media (min-width: 700px) { body { padding: 30px 0; } .page { background: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,.10); } }
        @media (max-width: 699px) { body { background: #fff; } .page { padding: 18px 14px 30px; } textarea { min-height: 700px; } }
    </style>
</head>
<body>
<div class="page">
    <h1>Récupération du matériel invendu</h1>
    <form method="post" action="RecuperationInvendus_inc.php">
        <div class="form-group">
            <label for="objet">Objet</label>
            <input type="text" id="objet" name="objet" value="<?php echo htmlspecialchars($objet_defaut, ENT_QUOTES, 'UTF-8'); ?>" required>
        </div>
        <div class="form-group">
            <label for="to">Destinataires cachés</label>
            <input type="text" id="to" name="to" value="<?php echo htmlspecialchars($mail, ENT_QUOTES, 'UTF-8'); ?>" required>
        </div>
        <p class="info"><?php echo count($emails); ?> adresse(s) valide(s) et unique(s) sélectionnée(s).</p>
        <div class="form-group">
            <label for="message">Message</label>
            <textarea id="message" name="message" required><?php echo htmlspecialchars($message_defaut, ENT_QUOTES, 'UTF-8'); ?></textarea>
        </div>
        <button type="submit">Envoyer</button>
    </form>
</div>
</body>
</html>
