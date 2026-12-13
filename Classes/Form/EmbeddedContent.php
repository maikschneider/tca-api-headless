<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use MaikSchneider\TcaApiHeadless\Composition\PageContentReader;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * The content elements a form shows, in a ContentElement element or as the
 * message of a Confirmation finisher: composed like the records of a
 * shortcut on the form's page, never rendered. Each is left out (null)
 * unless the visitor may see it in the request language, on a page they may
 * access, as a content type the site delivers. The form never contains
 * itself.
 *
 * @internal
 */
final readonly class EmbeddedContent
{
    public function __construct(private PageContentReader $pageContentReader)
    {
    }

    /**
     * @param list<mixed> $uids the contentElementUid of each, as configured
     * @param array<string, mixed> $form the row of the form content element
     * @return list<array<string, mixed>|null> the content of each, null for none
     */
    public function read(array $uids, array $form, ServerRequestInterface $request): array
    {
        // No content element has the uid 0.
        return $this->pageContentReader->readElements(array_map(self::uid(...), $uids), (int)$form['pid'], self::identities($form), $request);
    }

    /**
     * The uids a form content element is known by: that of the record of the
     * default language and that of its translation.
     *
     * @param array<string, mixed> $form
     * @return list<int>
     */
    public static function identities(array $form): array
    {
        return array_values(array_unique(array_filter([(int)$form['uid'], (int)($form['_LOCALIZED_UID'] ?? 0), (int)($form['l18n_parent'] ?? 0)])));
    }

    /**
     * The uid of a content element as EXT:form takes it; 0 for none.
     */
    public static function uid(mixed $uid): int
    {
        return MathUtility::canBeInterpretedAsInteger($uid) && (int)$uid > 0 ? (int)$uid : 0;
    }
}
