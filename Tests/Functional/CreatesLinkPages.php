<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional;

use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * Link pages and shortcuts to them below page 1500 of Fixtures/pages_shortcuts.csv,
 * with German translations of 1530 and 1533. TYPO3 13 stores the link in "url",
 * 14 in "link", a typolink that can lead to a page; those pages only exist on 14.
 */
trait CreatesLinkPages
{
    private function createLinkPages(): void
    {
        $isV13 = (new Typo3Version())->getMajorVersion() < 14;
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $insert = static function (int $uid, int $doktype, string $title, array $fields) use ($connection): void {
            $connection->insert('pages', [
                'uid' => $uid,
                'pid' => 1500,
                'title' => $title,
                'slug' => '/shortcuts/' . strtolower(str_replace(' ', '-', $title)),
                'doktype' => $doktype,
                'sorting' => 6000 + $uid,
            ] + $fields);
        };
        $link = static function (int $uid, string $title, string $link, int $parent = 0) use ($insert, $isV13): void {
            $insert($uid, 3, $title, [($isV13 ? 'url' : 'link') => $link, 'sys_language_uid' => $parent > 0 ? 1 : 0, 'l10n_parent' => $parent]);
        };

        $link(1530, 'External', 'https://typo3.org/');
        $link(1580, 'Extern', 'https://typo3.org/de/', 1530);
        $link(1531, 'Mail', 'mailto:info@example.org');
        $link(1532, 'Without link', '');
        $insert(1536, 4, 'To external link', ['shortcut' => 1530]);
        if ($isV13) {
            return;
        }
        $link(1533, 'To a page', 't3://page?uid=1510');
        $link(1583, 'Zu einer Seite', 't3://page?uid=1510', 1533);
        $link(1534, 'To a shortcut', 't3://page?uid=1505');
        $link(1535, 'To a hidden page', 't3://page?uid=1511');
        $link(1537, 'To a looping shortcut', 't3://page?uid=1538');
        $insert(1538, 4, 'To a looping link', ['shortcut' => 1537]);
        $link(1539, 'To a section', 't3://page?uid=1510#12');
        $link(1540, 'With parameters', 't3://page?uid=1510&tx_example[id]=7');
        $link(1541, 'In a new window', 'https://typo3.org/ _blank - "TYPO3"');
    }
}
