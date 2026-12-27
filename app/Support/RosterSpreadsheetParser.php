<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use ZipArchive;

final class RosterSpreadsheetParser
{
    public const MAX_FILE_KB = 2048;

    public const MAX_FILE_BYTES = 2 * 1024 * 1024;

    public const MAX_ROWS = 5000;

    private const MAX_REPORTED_ERRORS = 15;

    /** @var array<string, list<string>> */
    private const HEADER_ALIASES = [
        'email' => ['email', 'mail', 'adresseemail', 'emailetudiant', 'courriel'],
        'apogee' => ['apogee', 'numeroapogee', 'numapogee', 'codeapogee'],
        'prenom' => ['prenom', 'firstname'],
        'nom' => ['nom', 'nomdefamille', 'lastname'],
        'niveau' => ['niveau', 'filiere', 'filiereniveau', 'classe', 'niveaufiliere'],
    ];

    /**
     * Parses and validates an uploaded CSV or XLSX official ENSET roster file.
     *
     * @return list<array{email: string, prenom: ?string, nom: ?string, apogee: string, niveau: string}>
     */
    public static function parse(UploadedFile $file): array
    {
        $rawRows = self::rows($file);

        $headerRow = array_shift($rawRows);
        $columns = self::resolveColumns($headerRow);

        $validated = [];
        $errors = [];
        $seenEmails = [];
        $seenApogees = [];
        $allowedNiveaux = array_flip(Niveaux::ALL);

        foreach ($rawRows as $index => $row) {
            $line = $index + 2;

            $emailRaw = (string) ($row[$columns['email']] ?? '');
            $apogeeRaw = (string) ($row[$columns['apogee']] ?? '');
            $niveauRaw = (string) ($row[$columns['niveau']] ?? '');

            if (trim($emailRaw) === '' && trim($apogeeRaw) === '' && trim($niveauRaw) === '') {
                continue;
            }

            if (count($validated) >= self::MAX_ROWS) {
                throw ValidationException::withMessages([
                    'file' => __('Le fichier dépasse la limite autorisée de :max lignes.', ['max' => self::MAX_ROWS]),
                ]);
            }

            $email = Str::lower(trim($emailRaw));
            $apogee = self::normalizeApogee($apogeeRaw);
            $niveau = Str::upper(trim($niveauRaw));
            $prenom = self::nameCell($row, $columns['prenom']);
            $nom = self::nameCell($row, $columns['nom']);

            $rowFailed = false;

            if ($email === '' || ! preg_match(StudentIdentity::STUDENT_EMAIL, $email)) {
                $errors[] = __('Ligne :ligne : adresse e-mail invalide « :valeur ».', ['ligne' => $line, 'valeur' => trim($emailRaw)]);
                $rowFailed = true;
            } else {
                $derived = StudentIdentity::deriveNamesFromEmail($email);
                $names = $derived === null ? null : ['prenom' => $prenom ?? $derived['prenom'], 'nom' => $nom ?? $derived['nom']];
                if (
                    $names === null
                    || StudentIdentity::validatePersonName($names['prenom']) !== null
                    || StudentIdentity::validatePersonName($names['nom']) !== null
                ) {
                    $errors[] = __('Ligne :ligne : le nom ou le prénom de « :valeur » n’est pas valide.', ['ligne' => $line, 'valeur' => $email]);
                    $rowFailed = true;
                }
            }

            if (($apogeeError = StudentIdentity::validateApogee($apogee)) !== null) {
                $errors[] = __('Ligne :ligne : Apogée invalide « :valeur » (:erreur).', [
                    'ligne' => $line,
                    'valeur' => trim($apogeeRaw),
                    'erreur' => $apogeeError,
                ]);
                $rowFailed = true;
            }

            if (! isset($allowedNiveaux[$niveau])) {
                $errors[] = __('Ligne :ligne : niveau invalide « :valeur ».', ['ligne' => $line, 'valeur' => trim($niveauRaw)]);
                $rowFailed = true;
            }

            if ($email !== '' && isset($seenEmails[$email])) {
                $errors[] = __('Ligne :ligne : adresse e-mail en doublon « :valeur ».', ['ligne' => $line, 'valeur' => $email]);
                $rowFailed = true;
            }

            if ($apogee !== '' && isset($seenApogees[$apogee])) {
                $errors[] = __('Ligne :ligne : numéro Apogée en doublon « :valeur ».', ['ligne' => $line, 'valeur' => $apogee]);
                $rowFailed = true;
            }

            if ($email !== '') {
                $seenEmails[$email] = true;
            }
            if ($apogee !== '') {
                $seenApogees[$apogee] = true;
            }

            if (! $rowFailed) {
                $validated[] = [
                    'email' => $email,
                    'prenom' => $prenom,
                    'nom' => $nom,
                    'apogee' => $apogee,
                    'niveau' => $niveau,
                ];
            }
        }

        if ($errors !== []) {
            $shown = array_slice($errors, 0, self::MAX_REPORTED_ERRORS);
            $extra = count($errors) - count($shown);
            $message = implode(' ', $shown);
            if ($extra > 0) {
                $message .= ' '.__('(+ :count autre(s) erreur(s)).', ['count' => $extra]);
            }

            throw ValidationException::withMessages(['file' => $message]);
        }

        if ($validated === []) {
            throw ValidationException::withMessages([
                'file' => __('Le fichier ne contient aucune ligne étudiante exploitable.'),
            ]);
        }

        return $validated;
    }

    /**
     * @return list<list<string>>
     */
    public static function rows(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['csv', 'xlsx'], true)) {
            throw ValidationException::withMessages([
                'file' => __('Format non pris en charge. Importez un fichier CSV ou Excel (.xlsx).'),
            ]);
        }

        $path = $file->getRealPath();
        $bytes = $path !== false ? @file_get_contents($path) : false;

        if ($bytes === false || $bytes === '' || strlen($bytes) > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages([
                'file' => __('Le fichier doit être valide, non vide et ne pas dépasser 2 Mo.'),
            ]);
        }

        $rawRows = $extension === 'csv'
            ? self::parseCsv($bytes)
            : self::parseXlsx($path, $bytes);

        if ($rawRows === []) {
            throw ValidationException::withMessages([
                'file' => __('Le fichier est vide ou ne contient aucune ligne d’en-tête.'),
            ]);
        }

        return $rawRows;
    }

    /**
     * @return list<list<string>>
     */
    private static function parseCsv(string $bytes): array
    {
        if (str_contains($bytes, "\0") || ! mb_check_encoding($bytes, 'UTF-8')) {
            throw ValidationException::withMessages([
                'file' => __('Le fichier CSV doit être encodé en UTF-8 valide.'),
            ]);
        }

        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw ValidationException::withMessages([
                'file' => __('Impossible de lire le fichier CSV.'),
            ]);
        }

        fwrite($stream, $bytes);
        rewind($stream);

        $firstLine = fgets($stream);
        if ($firstLine === false) {
            fclose($stream);

            return [];
        }

        $delimiter = self::detectDelimiter($firstLine);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
            $rows[] = array_map(static fn (mixed $cell): string => (string) $cell, $row);
        }
        fclose($stream);

        return $rows;
    }

    private static function detectDelimiter(string $headerLine): string
    {
        $counts = [
            ';' => substr_count($headerLine, ';'),
            ',' => substr_count($headerLine, ','),
            "\t" => substr_count($headerLine, "\t"),
        ];
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * @return list<list<string>>
     */
    private static function parseXlsx(string $path, string $bytes): array
    {
        if (! str_starts_with($bytes, "PK\x03\x04") || ! class_exists(ZipArchive::class) || ! function_exists('simplexml_load_string')) {
            throw ValidationException::withMessages([
                'file' => __('Le fichier Excel (.xlsx) est invalide ou illisible.'),
            ]);
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages([
                'file' => __('Le fichier Excel (.xlsx) est invalide ou illisible.'),
            ]);
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false) {
                throw ValidationException::withMessages([
                    'file' => __('Le fichier Excel (.xlsx) est invalide ou illisible.'),
                ]);
            }

            $sharedStrings = self::readSharedStrings($zip);
            $sheetPath = self::findFirstWorksheetPath($zip);
            if ($sheetPath === null) {
                throw ValidationException::withMessages([
                    'file' => __('Aucune feuille de calcul trouvée dans le fichier Excel (.xlsx).'),
                ]);
            }

            $sheetXml = $zip->getFromName($sheetPath);
            if (! is_string($sheetXml) || $sheetXml === '') {
                throw ValidationException::withMessages([
                    'file' => __('Le fichier Excel (.xlsx) est invalide ou illisible.'),
                ]);
            }

            return self::extractWorksheetRows($sheetXml, $sharedStrings);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<string>
     */
    private static function readSharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if (! is_string($xml) || $xml === '') {
            return [];
        }

        $doc = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if (! $doc instanceof SimpleXMLElement) {
            return [];
        }

        $strings = [];
        foreach ($doc->si as $si) {
            $strings[] = self::extractTextFromRichNode($si);
        }

        return $strings;
    }

    private static function extractTextFromRichNode(SimpleXMLElement $node): string
    {
        if (isset($node->t)) {
            return (string) $node->t;
        }

        $text = '';
        if (isset($node->r)) {
            foreach ($node->r as $run) {
                $text .= (string) ($run->t ?? '');
            }
        }

        return $text;
    }

    private static function findFirstWorksheetPath(ZipArchive $zip): ?string
    {
        if ($zip->locateName('xl/worksheets/sheet1.xml') !== false) {
            return 'xl/worksheets/sheet1.xml';
        }

        $candidates = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (is_string($name) && preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                $candidates[] = $name;
            }
        }

        if ($candidates === []) {
            return null;
        }

        sort($candidates, SORT_NATURAL);

        return $candidates[0];
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<list<string>>
     */
    private static function extractWorksheetRows(string $xml, array $sharedStrings): array
    {
        $doc = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if (! $doc instanceof SimpleXMLElement || ! isset($doc->sheetData)) {
            throw ValidationException::withMessages([
                'file' => __('Le fichier Excel (.xlsx) est invalide ou illisible.'),
            ]);
        }

        $rows = [];
        foreach ($doc->sheetData->row as $rowNode) {
            $cells = [];
            $maxCol = -1;
            $fallbackCol = 0;

            foreach ($rowNode->c as $cell) {
                $ref = (string) ($cell['r'] ?? '');
                $colIndex = $ref !== '' ? self::columnReferenceToIndex($ref) : $fallbackCol;
                $fallbackCol = $colIndex + 1;
                if ($colIndex > $maxCol) {
                    $maxCol = $colIndex;
                }

                $type = (string) ($cell['t'] ?? '');
                if ($type === 's') {
                    $idx = (int) ($cell->v ?? -1);
                    $cells[$colIndex] = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $cells[$colIndex] = isset($cell->is) ? self::extractTextFromRichNode($cell->is) : '';
                } else {
                    $cells[$colIndex] = (string) ($cell->v ?? '');
                }
            }

            if ($maxCol < 0) {
                continue;
            }

            $dense = [];
            for ($c = 0; $c <= $maxCol; $c++) {
                $dense[] = $cells[$c] ?? '';
            }
            $rows[] = $dense;
        }

        return $rows;
    }

    private static function columnReferenceToIndex(string $ref): int
    {
        if (! preg_match('/^([A-Z]+)/i', $ref, $match)) {
            return 0;
        }

        $letters = strtoupper($match[1]);
        $index = 0;
        $length = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    /**
     * @param  list<string>  $headerRow
     * @return array{email: int, prenom: ?int, nom: ?int, apogee: int, niveau: int}
     */
    private static function resolveColumns(array $headerRow): array
    {
        $mapping = [];
        foreach ($headerRow as $colIndex => $label) {
            $normalized = preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii(trim($label)))) ?? '';
            foreach (self::HEADER_ALIASES as $field => $aliases) {
                if (! isset($mapping[$field]) && in_array($normalized, $aliases, true)) {
                    $mapping[$field] = $colIndex;
                }
            }
        }

        $missing = array_values(array_diff(['email', 'apogee', 'niveau'], array_keys($mapping)));
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'file' => __('Colonnes obligatoires manquantes : :colonnes. Utilisez les en-têtes : email, apogee, niveau.', [
                    'colonnes' => implode(', ', $missing),
                ]),
            ]);
        }

        return [
            'email' => $mapping['email'],
            'prenom' => $mapping['prenom'] ?? null,
            'nom' => $mapping['nom'] ?? null,
            'apogee' => $mapping['apogee'],
            'niveau' => $mapping['niveau'],
        ];
    }

    private static function nameCell(array $row, ?int $column): ?string
    {
        $name = $column === null ? '' : StudentIdentity::formatName((string) ($row[$column] ?? ''));

        return $name === '' ? null : $name;
    }

    public static function normalizeApogee(string $raw): string
    {
        $trimmed = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $raw) ?? trim($raw);
        if (preg_match('/^([0-9]+)\.0+$/', $trimmed, $match)) {
            return $match[1];
        }

        // Excel / LibreOffice sometimes stores 8-10 digit numeric cells in scientific notation (e.g. 2.4001231E7).
        if (preg_match('/^([0-9]+)(?:\.([0-9]+))?[eE]\+?([0-9]{1,2})$/', $trimmed, $match)) {
            $intPart = $match[1];
            $fracPart = rtrim($match[2], '0');
            $exp = (int) $match[3];
            $fracLen = strlen($fracPart);

            if ($exp <= 12 && $fracLen <= $exp) {
                $expanded = ltrim($intPart.$fracPart.str_repeat('0', $exp - $fracLen), '0');

                return $expanded === '' ? '0' : $expanded;
            }
        }

        return $trimmed;
    }
}
