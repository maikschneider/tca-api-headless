<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
use MaikSchneider\TcaApiHeadless\RichText\HtmlToPortableText;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * Texts of EXT:form edited with an RTE as Portable Text, as the native
 * templates show them: TYPO3 14 renders their markup, TYPO3 13 escapes them,
 * some with line breaks.
 *
 * @internal
 */
final readonly class FormRichText
{
    public function __construct(
        private HtmlToPortableText $htmlToPortableText,
        private LinkProcessor $linkProcessor,
    ) {
    }

    /**
     * The HTML a native template shows of a text.
     */
    public static function html(string $text, bool $lineBreaks): string
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            return $text;
        }
        $html = htmlspecialchars($text);

        return $lineBreaks ? nl2br($html) : $html;
    }

    /**
     * @param list<string> $tags the markup of the RTE preset the text is edited with
     * @return list<array<string, mixed>>
     */
    public function portableText(string $html, array $tags, ServerRequestInterface $request): array
    {
        $context = ['request' => $request];

        return $this->htmlToPortableText->convert(
            $html,
            fn (string $href): ?string => $this->linkProcessor->url($href, new ColumnDefinition(null), $context),
            $tags,
        );
    }
}
