<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use TYPO3\CMS\Core\Crypto\Cipher\CipherService;
use TYPO3\CMS\Core\Crypto\Cipher\CipherValue;
use TYPO3\CMS\Core\Crypto\Cipher\KeyFactory;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\StringUtility;

/**
 * Encrypts the form state of an interaction at rest: it holds every value
 * sent so far, passwords too. XChaCha20-Poly1305 with a key derived from the
 * encryption key and the interaction's uid as additional data, so a state
 * can't be moved to another interaction. TYPO3 14 brings this as its
 * CipherService; for TYPO3 13 the same primitives, key and format are used
 * directly.
 *
 * @internal
 */
final readonly class StateCipher
{
    /** The context of the derived key. */
    private const SEED = self::class;

    public function encrypt(#[\SensitiveParameter] string $state, int $interaction): string
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore class.notFound, class.notFound, class.notFound, class.notFound (TYPO3 14 brings the cipher)
            return GeneralUtility::makeInstance(CipherService::class)->encrypt($state, (new KeyFactory())->deriveSharedKeyFromEncryptionKey(self::SEED), (string)$interaction)->encode();
        }
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($state, (string)$interaction, $nonce, self::key());

        return StringUtility::base64urlEncode(json_encode(
            ['nonce' => StringUtility::base64urlEncode($nonce), 'cipher' => StringUtility::base64urlEncode($cipher)],
            JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @throws \Exception if the state was not encrypted for this interaction with this encryption key
     */
    public function decrypt(string $encrypted, int $interaction): string
    {
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            // @phpstan-ignore class.notFound, class.notFound, class.notFound, class.notFound, class.notFound (TYPO3 14 brings the cipher)
            return GeneralUtility::makeInstance(CipherService::class)->decrypt(CipherValue::fromSerialized($encrypted), (new KeyFactory())->deriveSharedKeyFromEncryptionKey(self::SEED), (string)$interaction);
        }
        $decode = static fn (mixed $value): string => \is_string($value) ? (StringUtility::base64urlDecode($value) ?: '') : '';
        $data = json_decode($decode($encrypted), true);
        $nonce = $decode($data['nonce'] ?? null);
        $cipher = $decode($data['cipher'] ?? null);
        $state = \strlen($nonce) === SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
            ? sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, (string)$interaction, $nonce, self::key())
            : false;

        return \is_string($state) ? $state : throw new \RuntimeException('The form state could not be decrypted.', 1796050701);
    }

    /**
     * Like KeyFactory::deriveSharedKeyFromEncryptionKey() of TYPO3 14.
     */
    private static function key(): string
    {
        $encryptionKey = $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? null;
        if (!\is_string($encryptionKey) || $encryptionKey === '') {
            throw new \RuntimeException('No encryption key configured.', 1796050702);
        }
        if (\strlen($encryptionKey) !== SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES) {
            $encryptionKey = hash('sha3-256', $encryptionKey, true);
        }

        return sodium_crypto_kdf_derive_from_key(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 1, hash('xxh64', self::SEED, true), $encryptionKey);
    }
}
