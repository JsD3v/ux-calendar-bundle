<?php

namespace JeanSebastienChristophe\CalendarBundle\Twig;

use JeanSebastienChristophe\CalendarBundle\Contract\CalendarEventInterface;
use JeanSebastienChristophe\CalendarBundle\Security\CalendarPermissions;
use JeanSebastienChristophe\CalendarBundle\Security\EventAccessChecker;
use JeanSebastienChristophe\CalendarBundle\Service\ThemeDetector;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class CalendarExtension extends AbstractExtension
{
    // Subresource Integrity hashes of the pinned CDN files, computed from the
    // npm tarballs. Changing a version means recomputing its hash.
    private const BOOTSTRAP_CSS_SRI = 'sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH';
    private const BOOTSTRAP_JS_SRI = 'sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz';
    private const BOOTSTRAP_ICONS_SRI = 'sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+';

    public function __construct(
        private readonly ThemeDetector $themeDetector,
        private readonly string $configuredTheme = 'bootstrap',
        private readonly bool $includeCdnAssets = false,
        private readonly ?AssetMapperInterface $assetMapper = null,
        private readonly string $colorScheme = 'light',
        private readonly bool $dragAndDrop = false,
        private readonly ?EventAccessChecker $accessChecker = null,
        private readonly bool $realtimeEnabled = false,
        private readonly string $realtimeTopic = 'ux-calendar',
        private readonly bool $realtimePrivate = false,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('calendar_theme_css', [$this, 'getThemeCss'], [
                'is_safe' => ['html']
            ]),
            new TwigFunction('calendar_framework_css', [$this, 'getFrameworkCss'], [
                'is_safe' => ['html']
            ]),
            new TwigFunction('calendar_framework_js', [$this, 'getFrameworkJs'], [
                'is_safe' => ['html']
            ]),
            new TwigFunction('calendar_theme', [$this, 'getTheme']),
            new TwigFunction('calendar_color_scheme_attributes', [$this, 'getColorSchemeAttributes'], [
                'is_safe' => ['html']
            ]),
            new TwigFunction('calendar_drag_and_drop', [$this, 'isDragAndDropEnabled']),
            new TwigFunction('calendar_is_draggable', [$this, 'isDraggable']),
            new TwigFunction('calendar_realtime', [$this, 'getRealtime']),
        ];
    }

    /**
     * Attributes carrying `calendar.color_scheme`, to print on any element
     * containing calendar markup. Light prints nothing: it is what the styles
     * already are, and what the application may have customized.
     *
     * data-bs-theme is what Bootstrap's own components look at. It has no
     * "auto" value, so the Stimulus controller resolves that one.
     */
    public function getColorSchemeAttributes(): string
    {
        return match ($this->colorScheme) {
            'dark' => ' data-calendar-color-scheme="dark" data-bs-theme="dark"',
            'auto' => ' data-calendar-color-scheme="auto"',
            default => '',
        };
    }

    public function isDragAndDropEnabled(): bool
    {
        return $this->dragAndDrop;
    }

    /**
     * Only offers what the server would accept: the move action asks for the
     * same permission.
     */
    public function isDraggable(CalendarEventInterface $event): bool
    {
        return $this->dragAndDrop
            && $event->getId() !== null
            && ($this->accessChecker === null || $this->accessChecker->isGranted(CalendarPermissions::EDIT, $event));
    }

    /**
     * @return array{topic: string, private: bool}|null null when disabled
     */
    public function getRealtime(): ?array
    {
        return $this->realtimeEnabled
            ? ['topic' => $this->realtimeTopic, 'private' => $this->realtimePrivate]
            : null;
    }

    public function getTheme(): string
    {
        if ($this->configuredTheme === 'auto') {
            return $this->themeDetector->detectTheme();
        }

        return $this->configuredTheme;
    }

    public function getThemeCss(): string
    {
        $theme = $this->getTheme();

        // Use AssetMapper logical paths
        $coreUrl = '/bundles/calendar/styles/calendar-core.css';
        if ($this->assetMapper !== null) {
            $coreAsset = $this->assetMapper->getAsset('@calendar-bundle/styles/calendar-core.css');
            $coreUrl = $coreAsset ? $coreAsset->publicPath : $coreUrl;
        }
        $coreCSS = '<link rel="stylesheet" href="' . $coreUrl . '">';

        $themeFile = match($theme) {
            'bootstrap' => '@calendar-bundle/styles/themes/bootstrap.css',
            'tailwind' => '@calendar-bundle/styles/themes/tailwind.css',
            default => '@calendar-bundle/styles/themes/default.css',
        };

        $themeUrl = str_replace('@calendar-bundle/', '/bundles/calendar/', $themeFile);
        if ($this->assetMapper !== null) {
            $themeAsset = $this->assetMapper->getAsset($themeFile);
            $themeUrl = $themeAsset ? $themeAsset->publicPath : $themeUrl;
        }
        $themeCSS = '<link rel="stylesheet" href="' . $themeUrl . '">';

        return $coreCSS . "\n" . $themeCSS;
    }

    public function getFrameworkCss(): string
    {
        if (!$this->shouldIncludeBootstrapCdnAssets()) {
            return '';
        }

        return implode("\n", [
            '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="' . self::BOOTSTRAP_CSS_SRI . '" crossorigin="anonymous">',
            '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="' . self::BOOTSTRAP_ICONS_SRI . '" crossorigin="anonymous">',
        ]);
    }

    public function getFrameworkJs(): string
    {
        if (!$this->shouldIncludeBootstrapCdnAssets()) {
            return '';
        }

        return '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="' . self::BOOTSTRAP_JS_SRI . '" crossorigin="anonymous" defer></script>';
    }

    private function shouldIncludeBootstrapCdnAssets(): bool
    {
        return $this->includeCdnAssets && $this->getTheme() === 'bootstrap';
    }
}
