<?php

class HtmlScrapt
{
    protected string $captcha;
    protected string $input;
    protected string $limit;
    protected string $option;
    protected string $swalBlock;
    protected string $swalField;

    public function __construct()
    {
        $this->captcha   = '/class=["\']([^"\']+)["\'][^>]*data-sitekey=["\']([^"\']+)["\'][^>]*>/i';
        $this->input     = '/<input[^>]*name=["\'](.*?)["\'][^>]*value=["\'](.*?)["\'][^>]*>/i';
        $this->limit     = '/(\d{1,})\/(\d{1,})/';
        $this->option    = '/<option\s+value=["\']([^"\']+)["\'][^>]*>/i';
        $this->swalBlock = '/Swal\.fire\(\s*\{([^}]+)\}\s*\)/s';
        $this->swalField = '/\b(title|text|icon)\s*:\s*[\'"]([^\'"]+)[\'"]/i';
    }

    private function scrap(string $pattern, string $html): array
    {
        preg_match_all($pattern, $html, $matches);
        return $matches;
    }

    private function getCaptcha(string $html): array
    {
        $data  = [];
        $scrap = $this->scrap($this->captcha, $html);

        $count = min(count($scrap[1] ?? []), count($scrap[2] ?? []));
        for ($i = 0; $i < $count; $i++) {
            $data[$scrap[1][$i]] = $scrap[2][$i];
        }

        return $data;
    }

    private function getOptionValues(string $html): array
    {
        $scrap = $this->scrap($this->option, $html);
        return $scrap[1] ?? [];
    }

    private function getInput(string $html, int $form = 1): array
    {
        $data  = [];
        $forms = explode('<form', $html);
        if (!isset($forms[$form])) {
            return $data;
        }

        $formContent = $forms[$form];
        $scrap       = $this->scrap($this->input, $formContent);

        $count = min(count($scrap[1] ?? []), count($scrap[2] ?? []));
        for ($i = 0; $i < $count; $i++) {
            $data[$scrap[1][$i]] = $scrap[2][$i];
        }

        return $data;
    }

    public function parseSwalResponse(string $responseText): ?array
    {
        if (!preg_match_all($this->swalBlock, $responseText, $matches, PREG_SET_ORDER)) {
            if (str_contains($responseText, 'alert-danger')) {
                return [
                    'status' => false,
                    'title'  => 'Error',
                    'text'   => 'Gagal melakukan klaim',
                    'icon'   => '',
                ];
            }
            return null;
        }

        $hasAlertDanger = str_contains($responseText, 'alert-danger');

        foreach ($matches as $match) {
            $block  = $match[1];
            $fields = ['title' => '', 'text' => '', 'icon' => ''];

            if (preg_match_all($this->swalField, $block, $fieldMatches, PREG_SET_ORDER)) {
                foreach ($fieldMatches as $fm) {
                    $key = strtolower($fm[1]);
                    $fields[$key] = $fm[2];
                }
            }

            $title      = $fields['title'];
            $text       = $fields['text'];
            $icon       = $fields['icon'];
            $iconLower  = strtolower($icon);
            $titleLower = strtolower($title);

            if ($iconLower === 'success' || str_contains($titleLower, 'good job')) {
                return [
                    'status' => true,
                    'title'  => $title,
                    'text'   => $text,
                    'icon'   => $icon,
                ];
            }

            if ($iconLower === 'error' || $hasAlertDanger) {
                return [
                    'status' => false,
                    'title'  => $title !== '' ? $title : 'Error',
                    'text'   => $text !== '' ? $text : 'Gagal melakukan klaim',
                    'icon'   => $icon,
                ];
            }
        }

        return null;
    }

    public function Result(string $html, int $form = 1): array
    {
        $data = [];

        if (str_contains($html, '<title>')) {
            $titlePart = explode('<title>', $html);
            if (isset($titlePart[1])) {
                $data['title'] = explode('</title>', $titlePart[1])[0] ?? '';
            }
        } else {
            $data['title'] = '';
        }

        $data['cloudflare'] = str_contains($html, 'Just a moment...');
        $data['firewall']   = str_contains($html, 'Firewall');
        $data['locked']     = str_contains($html, 'Locked');
        $data['captcha']    = $this->getCaptcha($html);
        $data['options']    = $this->getOptionValues($html);

        $input         = $this->getInput($html, $form);
        $data['input'] = !empty($input) ? $input : $this->getInput($html, 2);
        $data['faucet'] = $this->scrap($this->limit, $html);
        $data['swal']   = $this->parseSwalResponse($html);

        return $data;
    }
}
