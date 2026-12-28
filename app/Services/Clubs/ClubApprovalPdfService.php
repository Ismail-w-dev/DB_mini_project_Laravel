<?php

namespace App\Services\Clubs;

use App\Support\AnneeUniversitaire;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;

class ClubApprovalPdfService
{
    /**
     * Generates the official ENSET Mohammedia signed approval PDF for a newly approved club.
     *
     * @param  array{
     *     reference: string,
     *     date: CarbonImmutable,
     *     club_name: string,
     *     categorie: string,
     *     email_club: ?string,
     *     description: string,
     *     president_name: string,
     *     president_apogee: ?string,
     *     president_niveau: ?string,
     *     sponsor_name: string,
     *     sponsor_department: ?string,
     *     admin_name: string,
     *     admin_title?: ?string,
     *     motif: string,
     *     signature_base64: ?string,
     *     members: list<array{prenom: string, nom: string, niveau: ?string, apogee: ?string, fonction: string, photo_base64: ?string}>
     * }  $data
     */
    public function generateApprovalPdf(array $data): string
    {
        $e = static fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $dateFormatted = $data['date']->format('d/m/Y');
        $year = AnneeUniversitaire::current($data['date'])->label();

        $rows = '';
        foreach ($data['members'] as $member) {
            $fullName = trim($member['prenom'].' '.$member['nom']);
            $photoHtml = ! empty($member['photo_base64'])
                ? '<img src="data:image/jpeg;base64,'.$member['photo_base64'].'" class="avatar" alt="" />'
                : '<div class="avatar-fallback">'.$e(mb_strtoupper(mb_substr($member['prenom'], 0, 1).mb_substr($member['nom'], 0, 1))).'</div>';

            $rows .= '<tr>'
                .'<td class="col-photo">'.$photoHtml.'</td>'
                .'<td><strong>'.$e($fullName).'</strong></td>'
                .'<td>'.$e($member['fonction']).'</td>'
                .'<td>'.$e($member['niveau'] ?? '—').'</td>'
                .'<td>'.$e($member['apogee'] ?? '—').'</td>'
                .'</tr>';
        }

        $signatureBlock = ! empty($data['signature_base64'])
            ? '<div class="sig-img-wrap"><img src="data:image/jpeg;base64,'.$data['signature_base64'].'" class="sig-img" alt="" /></div>'
            : '<div class="sig-digital">Document validé électroniquement</div>';

        $sponsorDept = $data['sponsor_department'] ? ' — '.$e($data['sponsor_department']) : '';
        $presApogee = $data['president_apogee'] ? ' (Apogée : '.$e($data['president_apogee']).')' : '';
        $presNiveau = $data['president_niveau'] ? ', étudiant(e) en '.$e($data['president_niveau']) : '';
        $adminTitle = $e($data['admin_title'] ?? 'Pour l\'Administration de l\'ENSET Mohammedia');

        $html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8" />
<style>
  @page { margin: 22mm 18mm 20mm 18mm; }
  body { font-family: DejaVu Sans, sans-serif; color: #162231; font-size: 10.5pt; line-height: 1.48; }
  .header { border-bottom: 3px solid #054b87; padding-bottom: 10px; margin-bottom: 18px; }
  .header-table { width: 100%; border-collapse: collapse; }
  .univ { font-size: 8.5pt; color: #4a5b70; text-transform: uppercase; letter-spacing: 0.4px; }
  .school { font-size: 13pt; font-weight: bold; color: #054b87; margin-top: 2px; }
  .sub { font-size: 9pt; color: #4a5b70; }
  .ref-box { text-align: right; font-size: 8.5pt; color: #4a5b70; }
  .ref-box strong { color: #054b87; font-size: 9.5pt; display: block; }
  .doc-title { text-align: center; background: #eef4fa; border: 1px solid #bfd3e8; padding: 10px 14px; margin: 16px 0 18px; }
  .doc-title h1 { margin: 0; font-size: 13.5pt; color: #054b87; text-transform: uppercase; letter-spacing: 0.6px; }
  .doc-title p { margin: 4px 0 0; font-size: 9pt; color: #36506c; }
  .statement { text-align: justify; margin: 0 0 14px; }
  .meta-table { width: 100%; border-collapse: collapse; margin: 12px 0 16px; font-size: 9.5pt; }
  .meta-table td { padding: 6px 9px; border: 1px solid #d5e0ec; vertical-align: top; }
  .meta-table td.label { width: 32%; background: #f6f9fc; font-weight: bold; color: #1f3b5b; }
  h2 { font-size: 11pt; color: #054b87; border-bottom: 1px solid #c9d8e8; padding-bottom: 4px; margin: 18px 0 8px; }
  .bureau-table { width: 100%; border-collapse: collapse; font-size: 9pt; margin-top: 6px; }
  .bureau-table th { background: #054b87; color: #ffffff; text-align: left; padding: 6px 8px; font-weight: bold; }
  .bureau-table td { padding: 6px 8px; border-bottom: 1px solid #dde6f0; vertical-align: middle; }
  .col-photo { width: 38px; text-align: center; }
  .avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; border: 1px solid #c9d8e8; }
  .avatar-fallback { width: 32px; height: 32px; border-radius: 50%; background: #dce8f5; color: #054b87; font-weight: bold; font-size: 9pt; text-align: center; line-height: 32px; }
  .motif-box { background: #f8fafc; border-left: 4px solid #054b87; padding: 8px 12px; margin: 12px 0; font-size: 9.5pt; }
  .footer-table { width: 100%; border-collapse: collapse; margin-top: 22px; }
  .footer-table td { vertical-align: top; width: 50%; }
  .sig-box { border: 1px solid #c9d8e8; padding: 10px 14px; text-align: center; background: #fbfdff; }
  .sig-title { font-size: 9pt; font-weight: bold; color: #054b87; text-transform: uppercase; }
  .sig-name { font-size: 10pt; font-weight: bold; margin-top: 4px; }
  .sig-img-wrap { margin: 8px 0 4px; }
  .sig-img { max-width: 150px; max-height: 68px; }
  .sig-digital { margin: 12px 0 6px; padding: 5px 8px; border: 1px dashed #054b87; color: #054b87; font-size: 8.5pt; font-weight: bold; }
  .sig-date { font-size: 8.5pt; color: #4a5b70; margin-top: 4px; }
  .footnote { margin-top: 18px; font-size: 8pt; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0; padding-top: 8px; }
</style>
</head>
<body>
  <div class="header">
    <table class="header-table">
      <tr>
        <td>
          <div class="univ">Université Hassan II de Casablanca</div>
          <div class="school">ENSET Mohammedia</div>
          <div class="sub">École Normale Supérieure de l'Enseignement Technique — Direction &amp; Vie Estudiantine</div>
        </td>
        <td class="ref-box">
          <strong>Réf. {$e($data['reference'])}</strong>
          Année universitaire {$e($year)}<br />
          Mohammedia, le {$e($dateFormatted)}
        </td>
      </tr>
    </table>
  </div>

  <div class="doc-title">
    <h1>Décision Officielle d'Approbation de Création de Club</h1>
    <p>Plateforme de Gestion de la Vie Estudiantine — ENSET Mohammedia</p>
  </div>

  <p class="statement">
    L'Administration de l'ENSET Mohammedia atteste par la présente avoir examiné et <strong>approuvé</strong> la demande de création du club étudiant <strong>« {$e($data['club_name'])} »</strong>, déposée par <strong>{$e($data['president_name'])}</strong>{$presApogee}{$presNiveau}, en qualité de Président(e) fondateur(trice), en date du <strong>{$e($dateFormatted)}</strong>.
  </p>

  <table class="meta-table">
    <tr><td class="label">Nom du club</td><td><strong>{$e($data['club_name'])}</strong></td></tr>
    <tr><td class="label">Catégorie</td><td>{$e($data['categorie'])}</td></tr>
    <tr><td class="label">Président(e) fondateur(trice)</td><td>{$e($data['president_name'])}{$presApogee}{$presNiveau}</td></tr>
    <tr><td class="label">Marraine / Parrain affecté(e)</td><td><strong>{$e($data['sponsor_name'])}</strong>{$sponsorDept}</td></tr>
    <tr><td class="label">Date d'approbation</td><td>{$e($dateFormatted)}</td></tr>
  </table>

  <div class="motif-box">
    <strong>Décision / Motif de l'administration :</strong><br />
    {$e($data['motif'])}
  </div>

  <h2>Trombinoscope du Bureau Fondateur ({$e($year)})</h2>
  <table class="bureau-table">
    <thead>
      <tr>
        <th class="col-photo">Photo</th>
        <th>Nom et prénom</th>
        <th>Fonction</th>
        <th>Niveau</th>
        <th>Apogée</th>
      </tr>
    </thead>
    <tbody>
      {$rows}
    </tbody>
  </table>

  <table class="footer-table">
    <tr>
      <td style="padding-right: 12px; font-size: 9pt; color: #475569;">
        Cette attestation officialise l'enregistrement du club sur la plateforme de la vie estudiantine de l'ENSET Mohammedia et l'ouverture de son mandat pour l'année universitaire {$e($year)}.
      </td>
      <td>
        <div class="sig-box">
          <div class="sig-title">{$adminTitle}</div>
          <div class="sig-name">{$e($data['admin_name'])}</div>
          {$signatureBlock}
          <div class="sig-date">Signé le {$e($dateFormatted)} · Réf. {$e($data['reference'])}</div>
        </div>
      </td>
    </tr>
  </table>

  <div class="footnote">
    Document officiel généré par la plateforme Vie Estudiantine ENSET Mohammedia — Référence {$e($data['reference'])}.
  </div>
</body>
</html>
HTML;

        return $this->render($html);
    }

    /**
     * Generates a clean printable A4 Trombinoscope PDF from structured bureau entries.
     *
     * @param  list<array{prenom: string, nom: string, niveau: ?string, apogee: ?string, fonction: string, photo_base64: ?string}>  $members
     */
    public function generateTrombinoscopePdf(string $clubName, ?string $subtitle, array $members, CarbonImmutable $date): string
    {
        $e = static fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $year = AnneeUniversitaire::current($date)->label();

        $cells = [];
        foreach ($members as $member) {
            $fullName = trim($member['prenom'].' '.$member['nom']);
            $photoHtml = ! empty($member['photo_base64'])
                ? '<img src="data:image/jpeg;base64,'.$member['photo_base64'].'" class="photo" alt="" />'
                : '<div class="photo-fallback">'.$e(mb_strtoupper(mb_substr($member['prenom'], 0, 1).mb_substr($member['nom'], 0, 1))).'</div>';

            $cells[] = '<div class="card">'
                .$photoHtml
                .'<div class="name">'.$e($fullName).'</div>'
                .'<div class="role">'.$e($member['fonction']).'</div>'
                .'<div class="meta">'.$e($member['niveau'] ?? '—').'</div>'
                .'</div>';
        }

        $gridRows = '';
        foreach (array_chunk($cells, 3) as $chunk) {
            $gridRows .= '<tr>';
            for ($i = 0; $i < 3; $i++) {
                $gridRows .= '<td class="grid-cell">'.($chunk[$i] ?? '').'</td>';
            }
            $gridRows .= '</tr>';
        }

        $subHtml = $subtitle ? '<p class="sub">'.$e($subtitle).'</p>' : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8" />
<style>
  @page { margin: 18mm; }
  body { font-family: DejaVu Sans, sans-serif; color: #162231; font-size: 10pt; }
  .head { border-bottom: 3px solid #054b87; padding-bottom: 10px; margin-bottom: 18px; }
  .head h1 { margin: 0; font-size: 15pt; color: #054b87; }
  .head .sub { margin: 4px 0 0; font-size: 9.5pt; color: #475569; }
  .grid { width: 100%; border-collapse: separate; border-spacing: 12px; }
  .grid-cell { width: 33.33%; vertical-align: top; }
  .card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 12px 10px; text-align: center; background: #fbfdff; }
  .photo { width: 78px; height: 78px; border-radius: 50%; object-fit: cover; border: 2px solid #054b87; margin-bottom: 8px; }
  .photo-fallback { width: 78px; height: 78px; border-radius: 50%; background: #dce8f5; color: #054b87; font-size: 20pt; font-weight: bold; line-height: 78px; margin: 0 auto 8px; }
  .name { font-weight: bold; font-size: 10pt; color: #0f172a; }
  .role { color: #054b87; font-weight: bold; font-size: 9pt; margin-top: 3px; }
  .meta { color: #64748b; font-size: 8.5pt; margin-top: 2px; }
</style>
</head>
<body>
  <div class="head">
    <h1>Trombinoscope — {$e($clubName)} ({$e($year)})</h1>
    {$subHtml}
  </div>
  <table class="grid">
    {$gridRows}
  </table>
</body>
</html>
HTML;

        return $this->render($html);
    }

    private function render(string $html): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsHtml5ParserEnabled(true);
        $options->setChroot(base_path());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
