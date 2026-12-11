<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Login;

use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The felogin settings of a site, read like the felogin plugin reads them from
 * its site set, with the set's defaults for sites without it.
 *
 * @internal
 */
final readonly class LoginSettings
{
    public const ENABLED = 'tca_api_headless.login.enabled';

    public const PASSWORD_RESET_PAGE = 'tca_api_headless.login.passwordResetPage';

    public function __construct(
        private Site $site,
    ) {
    }

    /**
     * The pages whose users may log in or recover their password: felogin.pid
     * with felogin.recursive levels below, or none when core does not check
     * the storage page of frontend users.
     *
     * @return list<int>
     */
    public function storagePageIds(): array
    {
        if (!($GLOBALS['TYPO3_CONF_VARS']['FE']['checkFeUserPid'] ?? false)) {
            return [];
        }

        return array_values(GeneralUtility::makeInstance(PageRepository::class)->getPageIdsRecursive(
            GeneralUtility::intExplode(',', $this->string('felogin.pid', '0'), true),
            (int)$this->string('felogin.recursive', '0'),
        ));
    }

    public function passwordResetPage(): int
    {
        return (int)$this->string(self::PASSWORD_RESET_PAGE, '0');
    }

    /**
     * Hours a recovery link is valid.
     */
    public function recoveryLifetime(): int
    {
        return (int)$this->string('felogin.forgotLinkHashValidTime', '12') ?: 12;
    }

    public function string(string $identifier, string $default): string
    {
        $value = $this->site->getSettings()->get($identifier, $default);

        return \is_scalar($value) ? (string)$value : $default;
    }
}
