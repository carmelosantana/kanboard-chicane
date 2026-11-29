<?php
require_once 'tests/units/Base.php';

use Kanboard\Core\Plugin\Loader;
use KanboardTests\units\Base;

class HarborTokensTest extends Base
{
    private const KIT_TOKENS = [
        'accent', 'background', 'border', 'card', 'chart-2', 'chart-4', 'chart-5',
        'destructive-text', 'foreground', 'highlight', 'muted', 'muted-foreground',
        'row-line', 'success', 'warning',
    ];

    public function testOwnCssHexOnlyAsTokenFallbacks(): void
    {
        $tokens = PLUGINS_DIR.'/Harbor/Assets/css/tokens.css';
        if (is_readable($tokens)) {
            $harbor = self::stripComments(file_get_contents($tokens));
            foreach (self::KIT_TOKENS as $token) {
                $this->assertMatchesRegularExpression('~--'.$token.'\s*:~', $harbor);
            }
        }

        $css = self::stripComments(file_get_contents(__DIR__.'/../Assets/css/race.css'));
        $kitTokens = implode('|', self::KIT_TOKENS);
        $outsideVar = preg_replace('~\bvar\(\s*--(?:'.$kitTokens.')\s*,[^()]*(?:\([^()]*\)[^()]*)*\)~', 'var()', $css);
        $this->assertDoesNotMatchRegularExpression(
            '~#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?|oklch)\(~i',
            $outsideVar,
            'Race colours in race.css must be Harbor token fallbacks.'
        );
        $this->assertDoesNotMatchRegularExpression('~\bvar\(\s*--[\w-]+\s*(?:,\s*)?\)~i', $css, 'Every var() needs a fallback.');
    }

    public function testTemplatesHaveNoStaticStyle(): void
    {
        $templates = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../Template'));
        foreach ($templates as $file) {
            if ($file->getExtension() === 'php') {
                $this->assertDoesNotMatchRegularExpression(
                    '~(?<![\w:-])style\s*=\s*(?:"(?! --[\w-]+:\s*<\?=)|\x27)~ix',
                    file_get_contents($file->getPathname()),
                    $file->getPathname()
                );
            }
        }
    }

    public function testRacePageLinksTokensOnlyWhenHarborIsLoaded(): void
    {
        $tokens = 'plugins/Harbor/Assets/css/tokens.css';
        $race = 'plugins/Chicane/Assets/css/race.css';
        $args = ['title' => 'Race', 'config' => []];
        $loader = $this->createMock(Loader::class);
        $this->container['pluginLoader'] = $loader;

        $loader->method('getPlugins')->willReturnOnConsecutiveCalls([], ['Harbor' => true]);
        $withoutHarbor = $this->container['template']->render('Chicane:race/page', $args);
        $this->assertStringNotContainsString($tokens, $withoutHarbor);
        $this->assertStringContainsString($race, $withoutHarbor);

        if (is_readable(PLUGINS_DIR.'/Harbor/Assets/css/tokens.css')) {
            $withHarbor = $this->container['template']->render('Chicane:race/page', $args);
            $this->assertMatchesRegularExpression('~'.preg_quote($tokens, '~').'.*'.preg_quote($race, '~').'~s', $withHarbor);
        }
    }

    private static function stripComments(string $css): string
    {
        return preg_replace('~/\*.*?\*/~s', '', $css);
    }
}
