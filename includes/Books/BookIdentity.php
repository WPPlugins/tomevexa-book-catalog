<?php

declare(strict_types=1);
namespace Tomevexa\BookCatalog\Books;
defined('ABSPATH') || exit;

/** Canonical identity helpers for works, editions and numbered volumes. */
final class BookIdentity
{
    /** @return array{title:string,base_title:string,volume:int} */
    public function titleIdentity(array $book): array
    {
        $title = sanitize_text_field((string) ($book['title'] ?? ''));
        $volume = $this->volumeNumber($book);
        $base = $this->stripVolumeSuffix($title);
        if ($base === '') $base = $title;
        return [
            'title' => $this->displayTitle($book),
            'base_title' => $this->canonicalWorkTitle($base),
            'volume' => $volume,
        ];
    }

    public function displayTitle(array $book): string
    {
        $title = sanitize_text_field((string) ($book['title'] ?? ''));
        if ($title === '') return '';
        $volume = $this->volumeNumber($book);
        if ($volume < 1) return $title;
        $base = $this->stripVolumeSuffix($title);
        if ($base === '') $base = $title;
        return sprintf('%s - Volume %d', $base, $volume);
    }

    public function volumeNumber(array $book): int
    {
        foreach (['volume_number','series_number'] as $key) {
            if (isset($book[$key]) && is_numeric($book[$key])) {
                $value = absint($book[$key]);
                if ($value > 0) return $value;
            }
        }
        foreach ([(string)($book['title']??''),(string)($book['subtitle']??''),wp_strip_all_tags((string)($book['description']??''))] as $value) {
            if ($value === '') continue;
            if (preg_match('/(?:volume|vol\.?|book|libro|tomo|parte)\s*(?:n(?:umero)?\.?\s*)?([0-9]{1,2}|[ivxlcdm]{1,8}|primo|prima|secondo|seconda|terzo|terza|quarto|quarta|quinto|quinta|sesto|sesta|settimo|settima|ottavo|ottava|nono|nona|decimo|decima)\b/iu', $value, $match)) {
                return $this->numberToken((string)$match[1]);
            }
        }
        return 0;
    }

    public function normalizeText(string $value): string
    {
        $value = remove_accents(wp_strip_all_tags($value));
        $value = function_exists('mb_strtolower') ? mb_strtolower($value,'UTF-8') : strtolower($value);
        return trim((string) preg_replace('/[^a-z0-9]+/u',' ',$value));
    }

    private function canonicalWorkTitle(string $title): string
    {
        $title = trim($title);
        $withoutArticle = preg_replace("/^(?:il|lo|la|i|gli|le|l['’])\\s*/iu", '', $title);
        return trim((string)$withoutArticle);
    }

    private function stripVolumeSuffix(string $title): string
    {
        $stripped = preg_replace('/\s*[-:–—]?\s*(?:volume|vol\.?|book|libro|tomo|parte)\s*(?:n(?:umero)?\.?\s*)?(?:[0-9]{1,2}|[ivxlcdm]{1,8}|primo|prima|secondo|seconda|terzo|terza|quarto|quarta|quinto|quinta|sesto|sesta|settimo|settima|ottavo|ottava|nono|nona|decimo|decima)\s*$/iu','',$title);
        return trim((string)$stripped," \t\n\r\0\x0B-:–—");
    }

    private function numberToken(string $token): int
    {
        $token = strtolower(trim($token));
        if (ctype_digit($token)) return absint($token);
        $words=['primo'=>1,'prima'=>1,'secondo'=>2,'seconda'=>2,'terzo'=>3,'terza'=>3,'quarto'=>4,'quarta'=>4,'quinto'=>5,'quinta'=>5,'sesto'=>6,'sesta'=>6,'settimo'=>7,'settima'=>7,'ottavo'=>8,'ottava'=>8,'nono'=>9,'nona'=>9,'decimo'=>10,'decima'=>10];
        if (isset($words[$token])) return $words[$token];
        return $this->romanToInt(strtoupper($token));
    }

    private function romanToInt(string $roman): int
    {
        if ($roman === '' || !preg_match('/^[IVXLCDM]+$/',$roman)) return 0;
        $map=['I'=>1,'V'=>5,'X'=>10,'L'=>50,'C'=>100,'D'=>500,'M'=>1000]; $total=0; $previous=0;
        for($i=strlen($roman)-1;$i>=0;$i--){$value=$map[$roman[$i]]??0;if($value<$previous)$total-=$value;else{$total+=$value;$previous=$value;}}
        return $total>0 && $total<=99 ? $total : 0;
    }
}
