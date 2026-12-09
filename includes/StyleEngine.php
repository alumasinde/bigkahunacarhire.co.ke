<?php
declare(strict_types=1);

/**
 * Versioned public style loader.
 *
 * Public styles have two layers:
 * 1. Shared foundation: reset, tokens, controls, forms, header, hero,
 *    sections, cards, footer and utilities.
 * 2. Active version: presentation overrides from the directory selected
 *    in config/design/active.ini (currently v1).
 *
 * Keeping the foundation outside the version directory prevents each
 * version from duplicating structural CSS while still allowing the version
 * to be switched from configuration.
 */
final class StyleEngine
{
    private array $config;
    private string $configPath;

    private const FOUNDATION_STYLES = [
        'components/00-tokens.css',
        'components/01-base.css',
        'components/02-buttons.css',
        'components/03-forms.css',
        'components/04-header.css',
        'components/05-hero.css',
        'components/06-sections.css',
        'components/07-cards.css',
        'components/08-footer.css',
        'components/09-utilities.css',
    ];

    public function __construct(?string $configPath = null)
    {
        $this->configPath = $configPath ?? APP_ROOT . '/config/design/active.ini';
        $config = parse_ini_file($this->configPath, true, INI_SCANNER_TYPED);

        if ($config === false) {
            throw new RuntimeException('Unable to load design configuration.');
        }

        $this->config = $config;
    }

    public function render(): string
    {
        $version = $this->version();
        $output = $this->themeMeta() . $this->fontStyles() . $this->variables();

        $bundle = 'css/bundle-' . $version . '.css';

        if ($this->bundleIsFresh($version)) {
            return $output . '<link rel="stylesheet" href="' . e(asset($bundle)) . '">';
        }

        foreach ($this->foundationStyles() as $style) {
            $href = asset('css/' . $style);
            $output .= '<link rel="stylesheet" href="' . e($href) . '">';
        }

        foreach ($this->versionStyles($version) as $style) {
            $href = asset('css/' . $version . '/' . $style);
            $output .= '<link rel="stylesheet" href="' . e($href) . '">';
        }

        return $output;
    }

    /**
     * The bundle is only used while it is newer than every source file,
     * so editing CSS without running bin/build-assets.php degrades to
     * the individual stylesheets instead of serving stale styles.
     */
    private function bundleIsFresh(string $version): bool
    {
        $cssRoot = APP_ROOT . '/public_html/assets/css';
        $bundle = $cssRoot . '/bundle-' . $version . '.css';

        if (!is_file($bundle)) {
            return false;
        }

        $bundleTime = filemtime($bundle);

        foreach (self::FOUNDATION_STYLES as $style) {
            $file = $cssRoot . '/' . $style;
            if (is_file($file) && filemtime($file) > $bundleTime) {
                return false;
            }
        }

        foreach ($this->versionStyles($version) as $style) {
            $file = $cssRoot . '/' . $version . '/' . $style;
            if (is_file($file) && filemtime($file) > $bundleTime) {
                return false;
            }
        }

        return true;
    }

    public function version(): string
    {
        $version = (string) ($this->config['application']['style_version'] ?? 'v1');

        if (!preg_match('/^v[0-9]+$/', $version)) {
            return 'v1';
        }

        $directory = APP_ROOT . '/public_html/assets/css/' . $version;

        return is_dir($directory) ? $version : 'v1';
    }

    private function themeMeta(): string
    {
        $color = trim((string) ($this->config['brand']['primary'] ?? ''));

        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            return '';
        }

        return '<meta name="theme-color" content="' . e($color) . '">';
    }

    private function fontStyles(): string
    {
        // Self-hosted variable font (no render-blocking Google Fonts request).
        // "Inter Fallback" is Arial resized to Inter's metrics so text does
        // not jump when the real font arrives (less layout shift / CLS).
        $local = trim((string) ($this->config['font']['font_local'] ?? ''));
        if ($local !== '' && preg_match('~^fonts/[A-Za-z0-9._-]+\.woff2$~', $local)
            && is_file(APP_ROOT . '/public_html/assets/' . $local)) {
            $href = e(base_url('assets/' . $local));
            return '<link rel="preload" href="' . $href . '" as="font" type="font/woff2" crossorigin>'
                . '<style>'
                . '@font-face{font-family:"Inter";font-style:normal;font-weight:100 900;font-display:swap;'
                . 'src:url("' . $href . '") format("woff2");'
                . 'unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}'
                . '@font-face{font-family:"Inter Fallback";src:local("Arial");'
                . 'ascent-override:90.44%;descent-override:22.52%;line-gap-override:0%;size-adjust:107.12%}'
                . '</style>';
        }

        $url = trim((string) ($this->config['font']['font_css_url'] ?? ''));

        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return '';
        }

        return '<link rel="preconnect" href="https://fonts.googleapis.com">'
            . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
            . '<link rel="stylesheet" href="' . e($url) . '">';
    }

    private function variables(): string
    {
        $variables = [];

        foreach (['brand', 'text', 'surface', 'layout', 'border', 'spacing', 'font'] as $section) {
            foreach ($this->config[$section] ?? [] as $key => $value) {
                if ($section === 'font' && ($key === 'font_css_url' || $key === 'font_local')) {
                    continue;
                }

                $name = '--' . $section . '-' . str_replace('_', '-', (string) $key);
                $variables[] = $name . ':' . e((string) $value);
            }
        }

        return '<style>:root{' . implode(';', $variables) . ';}</style>';
    }

    /**
     * @return list<string>
     */
    private function foundationStyles(): array
    {
        return array_values(array_filter(self::FOUNDATION_STYLES, function (string $style): bool {
            return is_file(APP_ROOT . '/public_html/assets/css/' . $style);
        }));
    }

    /**
     * @return list<string>
     */
    private function versionStyles(string $version): array
    {
        $manifest = APP_ROOT . '/public_html/assets/css/' . $version . '/manifest.php';

        if (!is_file($manifest)) {
            return [];
        }

        $styles = require $manifest;

        if (!is_array($styles)) {
            return [];
        }

        return array_values(array_filter($styles, static function (mixed $style): bool {
            return is_string($style)
                && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.css$/', $style) === 1;
        }));
    }
}

function style_links(): string
{
    static $html = null;

    if ($html === null) {
        $html = (new StyleEngine())->render();
    }

    return $html;
}
