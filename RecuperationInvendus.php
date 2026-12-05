<?php
include('connection.php');
include('variables.php');

$sqlmail = "SELECT DISTINCT `emailPerso`
            FROM `VenteSLAT`
            WHERE `Statut` LIKE 'Non vendu'
              AND `Origine` NOT LIKE 'FrancoisDesAlpes'";

$resultmail = mysqli_query($bdd, $sqlmail);
if (!$resultmail) {
    die("Erreur SQL VenteSLAT : " . mysqli_error($bdd));
}

$emails = array('contact.slat@cseairbus.com');
while ($rowmail = mysqli_fetch_assoc($resultmail)) {
    $adresse = trim((string) $rowmail['emailPerso']);
    if ($adresse !== '' && filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
        $emails[] = $adresse;
    }
}
$emails = array_values(array_unique($emails));
$mail = implode(';', $emails);
mysqli_close($bdd);

$objet_defaut = 'Journées SLAT - Matériel Invendu - Dates de récupération';

// Le contenu est directement du HTML afin de conserver la mise en forme dans l'éditeur.
// Le logo reste une image locale dans l'éditeur ; le script d'envoi la convertira en image CID.
$message_defaut = '<p>Bonjour,</p>'
    . '<p>Merci d\'avoir participé aux Journées SLAT en déposant votre matériel à la vente.</p>'
    . '<p>Malheureusement, une partie ou la totalité de vos articles n\'a pas trouvé preneur. '
    . 'Nous vous invitons donc à venir récupérer vos invendus à l\'Espace CSE, situé au 22 chemin de Garric à Toulouse.</p>'
    . '<p>Nous vous accueillerons aux dates suivantes :<br><strong>'
    . htmlspecialchars((string) $date_retour, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
    . '<p>Nous espérons que cette opération vous a apporté satisfaction et nous vous remercions pour votre confiance.</p>'
    . '<p>Au plaisir de vous retrouver prochainement lors de nos activités et événements.</p>'
    . '<p>Bien cordialement,<br><br>'
    . 'L’Équipe du SLAT<br>'
    . 'Secrétariat SLAT<br>'
    . '05 25 63 12 20<br>'
    . '31 chemin de Garric<br>'
    . '31200 Toulouse</p>'
    . '<p style="margin-top:24px;"><img src="logo.jpg" width="200" alt="Logo SLAT" '
    . 'style="display:block;width:200px;max-width:100%;height:auto;border:0;"></p>';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vente d'occasion du Slat</title>
    <style>
        * { box-sizing: border-box; }
        html { font-size: 16px; }
        body { margin: 0; padding: 0; background: #f2f2f2; color: #222; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; font-size: 16px; line-height: 1.5; }
        .page { width: 100%; max-width: 1000px; margin: 0 auto; padding: 30px; }
        h1 { margin: 0 0 26px; font-size: 25px; line-height: 1.2; font-weight: 600; }
        .form-group { margin-bottom: 22px; }
        label { display: block; margin-bottom: 8px; font-size: 16px; font-weight: 600; }
        input { display: block; width: 100%; height: 50px; border: 1px solid #aaa; border-radius: 6px; background: #fff; color: #222; font: inherit; padding: 12px 14px; }
        input:focus, .editor:focus { outline: none; border-color: #337ab7; box-shadow: 0 0 0 2px rgba(51,122,183,.15); }
        .info { margin: -13px 0 24px; color: #555; font-size: 14px; }
        .editor-shell { border: 1px solid #aaa; border-radius: 7px; overflow: hidden; background: #fff; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; padding: 9px; border-bottom: 1px solid #ccc; background: #f7f7f7; }
        .toolbar button, .toolbar select { min-height: 36px; border: 1px solid #c8c8c8; border-radius: 4px; background: #fff; color: #222; font: inherit; font-size: 14px; padding: 5px 9px; cursor: pointer; }
        .toolbar button:hover, .toolbar select:hover { background: #eaf2f8; border-color: #9dbbd3; }
        .toolbar button strong { font-size: 16px; }
        .toolbar .separator { width: 1px; height: 25px; margin: 0 3px; background: #ccc; }
        .toolbar select { max-width: 150px; }
        .toolbar input[type="color"] { width: 42px; height: 36px; padding: 3px; border: 1px solid #c8c8c8; border-radius: 4px; background: #fff; cursor: pointer; }
        .editor { min-height: 570px; padding: 22px 24px; color: #222; font-family: Arial, Helvetica, sans-serif; font-size: 16px; line-height: 1.6; overflow-wrap: break-word; }
        .editor p { margin: 0 0 16px; }
        .editor img { max-width: 100%; height: auto; }
        .editor:empty:before { content: "Rédigez votre message…"; color: #999; }
        .editor-note { margin: 8px 0 0; color: #666; font-size: 13px; }
        .send-button { display: block; width: 100%; min-height: 58px; margin-top: 26px; padding: 12px 20px; border: 0; border-radius: 6px; background: #337ab7; color: #fff; font: inherit; font-size: 19px; font-weight: 600; cursor: pointer; }
        .send-button:hover { background: #286090; }
        @media (min-width: 700px) { body { padding: 30px 0; } .page { background: #fff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,.10); } }
        @media (max-width: 699px) {
            body { background: #fff; }
            .page { padding: 18px 14px 30px; }
            .editor { min-height: 650px; padding: 16px; }
            .toolbar { gap: 4px; padding: 7px; }
            .toolbar button, .toolbar select { min-height: 38px; }
        }
    </style>
</head>
<body>
<div class="page">
    <h1>Pour envoyer un message aux personnes avec des articles invendus</h1>
    <form id="mailForm" method="post" action="RecuperationInvendus_inc.php">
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
            <label>Message</label>
            <div class="editor-shell">
                <div class="toolbar" role="toolbar" aria-label="Mise en forme du message">
                    <button type="button" data-command="bold" title="Gras"><strong>G</strong></button>
                    <button type="button" data-command="italic" title="Italique"><em>I</em></button>
                    <button type="button" data-command="underline" title="Souligné"><u>U</u></button>
                    <button type="button" data-command="strikeThrough" title="Barré"><s>S</s></button>
                    <span class="separator"></span>
                    <select id="blockFormat" aria-label="Style du paragraphe">
                        <option value="p">Texte normal</option>
                        <option value="h2">Titre</option>
                        <option value="h3">Sous-titre</option>
                        <option value="blockquote">Citation</option>
                    </select>
                    <button type="button" data-command="insertUnorderedList" title="Liste à puces">• Liste</button>
                    <button type="button" data-command="insertOrderedList" title="Liste numérotée">1. Liste</button>
                    <button type="button" data-command="justifyLeft" title="Aligner à gauche">⇤</button>
                    <button type="button" data-command="justifyCenter" title="Centrer">≡</button>
                    <button type="button" data-command="justifyRight" title="Aligner à droite">⇥</button>
                    <label for="textColor" style="margin:0 2px;font-size:13px;font-weight:400;">Couleur</label>
                    <input type="color" id="textColor" value="#222222" title="Couleur du texte">
                    <span class="separator"></span>
                    <button type="button" data-action="link" title="Insérer un lien">Lien</button>
                    <button type="button" data-action="image" title="Insérer une image">Image</button>
                    <input type="file" id="imageFile" accept="image/jpeg,image/png,image/gif" style="display:none">
                    <span class="separator"></span>
                    <button type="button" data-command="undo" title="Annuler">↶</button>
                    <button type="button" data-command="redo" title="Rétablir">↷</button>
                    <button type="button" data-command="removeFormat" title="Effacer la mise en forme">Effacer le format</button>
                </div>
                <div id="editor" class="editor" contenteditable="true" spellcheck="true"><?php echo $message_defaut; ?></div>
            </div>
            <textarea id="message" name="message" style="display:none;"></textarea>
            <p class="editor-note">Vous pouvez modifier le texte, appliquer une mise en forme, ajouter un lien ou insérer une image depuis votre ordinateur. Les images insérées sont intégrées au mail.</p>
        </div>
        <button class="send-button" type="submit">Envoyer le message</button>
    </form>
</div>
<script>
(function () {
    var editor = document.getElementById('editor');
    var form = document.getElementById('mailForm');
    var message = document.getElementById('message');
    var imageFile = document.getElementById('imageFile');
    var blockFormat = document.getElementById('blockFormat');
    var textColor = document.getElementById('textColor');
    var imageButton = document.querySelector('[data-action="image"]');
    var linkButton = document.querySelector('[data-action="link"]');
    var savedRange = null;

    function saveSelection() {
        var selection = window.getSelection();
        if (selection && selection.rangeCount > 0) {
            savedRange = selection.getRangeAt(0).cloneRange();
        }
    }

    function restoreSelection() {
        if (!savedRange) {
            editor.focus();
            return;
        }
        var selection = window.getSelection();
        selection.removeAllRanges();
        selection.addRange(savedRange);
        editor.focus();
    }

    editor.addEventListener('keyup', saveSelection);
    editor.addEventListener('mouseup', saveSelection);
    editor.addEventListener('focus', saveSelection);

    var commandButtons = document.querySelectorAll('[data-command]');
    for (var i = 0; i < commandButtons.length; i++) {
        commandButtons[i].addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        commandButtons[i].addEventListener('click', function () {
            editor.focus();
            document.execCommand(this.getAttribute('data-command'), false, null);
            saveSelection();
        });
    }

    blockFormat.addEventListener('mousedown', saveSelection);
    blockFormat.addEventListener('change', function () {
        restoreSelection();
        document.execCommand('formatBlock', false, this.value);
        saveSelection();
    });

    textColor.addEventListener('mousedown', saveSelection);
    textColor.addEventListener('change', function () {
        restoreSelection();
        document.execCommand('foreColor', false, this.value);
        saveSelection();
    });

    linkButton.addEventListener('mousedown', function (event) { event.preventDefault(); });
    linkButton.addEventListener('click', function () {
        restoreSelection();
        var url = window.prompt('Adresse du lien (https://…, mailto:…) :');
        if (url) {
            if (!/^https?:\/\//i.test(url) && !/^mailto:/i.test(url)) {
                url = 'https://' + url;
            }
            document.execCommand('createLink', false, url);
        }
        saveSelection();
    });

    imageButton.addEventListener('mousedown', function (event) { event.preventDefault(); });
    imageButton.addEventListener('click', function () {
        saveSelection();
        imageFile.click();
    });

    imageFile.addEventListener('change', function () {
        var file = this.files && this.files[0];
        if (!file) { return; }
        if (!/^image\/(jpeg|png|gif)$/.test(file.type)) {
            window.alert('Format non accepté. Utilisez une image JPG, PNG ou GIF.');
            this.value = '';
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            window.alert('L’image dépasse 2 Mo. Choisissez un fichier plus léger.');
            this.value = '';
            return;
        }
        var reader = new FileReader();
        reader.onload = function (event) {
            restoreSelection();
            var safeAlt = file.name.replace(/[&<>"']/g, '');
            var html = '<img src="' + event.target.result + '" alt="' + safeAlt + '" style="max-width:100%;height:auto;">';
            document.execCommand('insertHTML', false, html);
            saveSelection();
        };
        reader.onerror = function () { window.alert('Impossible de lire ce fichier image.'); };
        reader.readAsDataURL(file);
        this.value = '';
    });

    form.addEventListener('submit', function (event) {
        var html = editor.innerHTML.replace(/^\s+|\s+$/g, '');
        var textContent = editor.textContent || editor.innerText || '';
        if (!textContent.replace(/\s/g, '') && html.indexOf('<img') === -1) {
            event.preventDefault();
            window.alert('Le message est vide.');
            editor.focus();
            return false;
        }
        message.value = html;
    });
})();
</script>
</body>
</html>
