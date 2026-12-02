<?php
include('connection.php');
require_once 'inc/functions.php';
require_once 'inc/PHPExcel/PHPExcel.php';

// Reprendre exactement les données et les filtres de liste_ventes.php.
$sqlquery = "SELECT
    UPPER(`Nom`) AS Nom,
    `Prenom`,
    `Matricule`,
    `emailPerso` AS Email,
    `phoneNumber` AS Portable,
    `IBAN`,
    COUNT(`Id`) AS 'Article(s) Vendu(s)',
    SUM(`PrixArticle`) AS 'Total Vendeur'
FROM `VenteSLAT`
WHERE `Origine` <> 'FrancoisDesAlpes'
  AND `Statut` = 'Vendu'
GROUP BY Nom, Prenom, Matricule, Email, Portable, IBAN
ORDER BY Nom";

$result = $bdd->query($sqlquery);

if (!$result) {
    error_log('Erreur SQL dans generate_excel_katia.php : ' . $bdd->error);
    $bdd->close();
    die('Impossible de récupérer la liste des ventes.');
}

// Création du classeur Excel.
$objPHPExcel = new PHPExcel();
$objPHPExcel->getProperties()
    ->setCreator('SLAT')
    ->setTitle('Liste des ventes - Katia')
    ->setSubject('Récapitulatif des ventes');

$sheet = $objPHPExcel->setActiveSheetIndex(0);
$sheet->setTitle('Liste des ventes');

// Colonnes identiques à celles affichées dans liste_ventes.php.
$headers = array(
    'Nom',
    'Prenom',
    'Matricule',
    'Email',
    'Portable',
    'IBAN',
    'Article(s) Vendu(s)',
    'Total Vendeur',
    'Total - 3%'
);
$sheet->fromArray($headers, null, 'A1');

// Mise en forme de l'en-tête.
$sheet->getStyle('A1:I1')->getFont()->setBold(true);
$sheet->getStyle('A1:I1')->getAlignment()->setVertical(PHPExcel_Style_Alignment::VERTICAL_CENTER);
$sheet->getStyle('A1:I1')->getFill()
    ->setFillType(PHPExcel_Style_Fill::FILL_SOLID)
    ->getStartColor()->setRGB('D9EAF7');

// Ajout des lignes : IBAN déchiffré et montant net de commission (-3 %).
$excelRow = 2;
while ($row = $result->fetch_assoc()) {
    $iban = f_decrypt(APP_KEY, $row['IBAN']);
    $totalVendeur = (float) $row['Total Vendeur'];
    $totalMoinsCommission = 0.97 * $totalVendeur;

    // Les champs texte restent au format texte (notamment téléphone et IBAN).
    $textValues = array(
        $row['Nom'],
        $row['Prenom'],
        $row['Matricule'],
        $row['Email'],
        $row['Portable'],
        $iban
    );

    foreach ($textValues as $column => $value) {
        $sheet->setCellValueExplicitByColumnAndRow(
            $column,
            $excelRow,
            (string) $value,
            PHPExcel_Cell_DataType::TYPE_STRING
        );
    }

    $sheet->setCellValueByColumnAndRow(6, $excelRow, (int) $row['Article(s) Vendu(s)']);
    $sheet->setCellValueByColumnAndRow(7, $excelRow, $totalVendeur);
    $sheet->setCellValueByColumnAndRow(8, $excelRow, $totalMoinsCommission);

    $excelRow++;
}

$result->free();
$bdd->close();

$lastRow = $excelRow - 1;
if ($lastRow >= 2) {
    // Affichage des montants en euros et activation des filtres Excel.
    $sheet->getStyle('H2:I' . $lastRow)
        ->getNumberFormat()
        ->setFormatCode('#,##0.00 €');
    $sheet->setAutoFilter('A1:I' . $lastRow);
}

$sheet->freezePane('A2');

// Largeur des colonnes.
foreach (array('A', 'B', 'C', 'D', 'E') as $column) {
    $sheet->getColumnDimension($column)->setAutoSize(true);
}
$sheet->getColumnDimension('F')->setWidth(32);
$sheet->getColumnDimension('G')->setWidth(20);
$sheet->getColumnDimension('H')->setWidth(18);
$sheet->getColumnDimension('I')->setWidth(18);

// Envoi du fichier Excel au navigateur.
$filename = 'liste_ventes_Katia.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
$objWriter->save('php://output');
exit;
?>
