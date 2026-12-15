<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

/**
 * The media of page 8600 (Fixtures/Media/media.csv): a text and media element
 * with an autoplaying MP4, a WebM, an autoplaying MP3, an autoplaying YouTube
 * video, a Vimeo video, a QuickTime clip and a Dailymotion video (an online
 * media helper only the headless_media fixture registers); the page media is
 * the WebM. Page 8610 has a PeerTube video, whose helper the fixture registers
 * without provider.
 */
trait MediaFixture
{
    private const YOUTUBE_ID = 'M7lc1UVf-VE';
    private const VIMEO_ID = '76979871';
    private const DAILYMOTION_ID = 'x8abcd1';

    private function importMedia(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Media/media.csv');
        foreach (['clip.mp4', 'clip.webm', 'jingle.mp3', 'clip.mov'] as $file) {
            file_put_contents($this->instancePath . '/fileadmin/' . $file, 'no media');
        }
        // Online media files contain the media id.
        file_put_contents($this->instancePath . '/fileadmin/intro.youtube', self::YOUTUBE_ID);
        file_put_contents($this->instancePath . '/fileadmin/talk.vimeo', self::VIMEO_ID);
        file_put_contents($this->instancePath . '/fileadmin/pitch.dailymotion', self::DAILYMOTION_ID);
        file_put_contents($this->instancePath . '/fileadmin/lecture.peertube', 'abc123');
    }

    /**
     * The media descriptors of the text and media element 8601 by file reference title.
     *
     * @param array<string, mixed> $page the headless_pages response of page 8600
     * @return array<string, mixed>
     */
    private static function mediaIn(array $page): array
    {
        foreach ($page['regions']['main'] as $content) {
            if ($content['uid'] === 8601) {
                return array_combine(array_column(array_column($content['assets'], 'metadata'), 'title'), array_column($content['assets'], 'media'));
            }
        }
        self::fail('No content 8601');
    }
}
