<?php

/**
 * @noinspection PhpUnused
 */

namespace zardsama\weverse;

use Symfony\Component\HttpClient\CurlHttpClient;
use lsolesen\pel\PelDataWindow;
use lsolesen\pel\PelEntryAscii;
use lsolesen\pel\PelExif;
use lsolesen\pel\PelIfd;
use lsolesen\pel\PelJpeg;
use lsolesen\pel\PelTag;
use lsolesen\pel\PelTiff;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\HttpClient\Exception\TransportException;
use lsolesen\pel\PelException;
use Throwable;

class WeverseAPI {

    private const API_URL = 'https://global.apis.naver.com/weverse/wevweb';
    private const DEC_KEY = '1b9cb6378d959b45714bec49971ade22e6e24e42';

    private string $access_token;

    /**
     * @param string $email
     * @param string $password
     * @throws ClientException|TransportException
     * @throws WeverseException
     */
    public function __construct(string $email, string $password) {
        try {
            $curl = new CurlHttpClient();
            $res = $curl->request(
                'GET',
                'https://www.zardsama.net/util/cookieImport/api/cookie/getCookieValue/Weverse/we2_access_token'
            );
            $content = $res->getContent();
            $json = json_decode($content);
            $this->access_token = $json->data->value;
        } catch (Throwable $e) {
            throw new WeverseException($e->getMessage(), $e->getCode(), $e);
        }
        return $this->access_token;

        /*
        try {
            $client = new CurlHttpClient();
            $response  = $client->request(
                'POST',
                'https://accountapi.weverse.io/web/api/v4/auth/token/by-credentials',
                [
                    'headers' => [
                        'content-type: application/json',
                        'x-acc-app-secret: 5419526f1c624b38b10787e5c10b2a7a',
                        'x-acc-app-version: 3.3.6',
                        'x-acc-language: ko',
                        'x-acc-service-id: weverse',
                        'x-acc-trace-id: ' . md5(time()),
                    ],
                    'body' => json_encode([
                        'email' => $email,
                        'password' => $password,
                        'otpSessionId' => 'BY_PASS'
                    ]),
                    'timeout' => 5
                ]
            );

            $token = json_decode($response->getContent());
        } catch (ClientException|TransportException $e) {
            $message = json_decode($response->getContent(false));
            $message = empty($message->message) ? $e->getMessage() : $message->message;
            throw new WeverseException($message, $e->getCode());
        }

        $this->access_token = $token->accessToken;
        */
    }

    /**
     * Get Community List
     * @param string $communityId
     * @return array
     * @throws WeverseException
     */
    public function artistTabPost(string $communityId) : array
    {
        $json = $this->globalAPI(
            '/post/v1.0/community-' . $communityId . '/artistTabPosts?' .
            $this->baseParam() .
            '&fieldSet=postsV1&limit=20&pagingType=CURSOR'
        );
        return array_reverse($json->data);
    }

    /**
     * Get Community Detail
     * @param string $postId
     * @return object
     * @throws WeverseException
     */
    public function post(string $postId) : object
    {
        return $this->globalAPI(
            '/post/v1.0/post-' . $postId . '?' .
            $this->baseParam() .
            '&fieldSet=postV1'
        );
    }

    /**
     * Download attachment photo
     * @param object $post
     * @param string $path
     * @return array
     * @throws WeverseException
     */
    public function photo(object $post, string $path) : array
    {
        $success = [];

        $photos = $post->attachment->photo ?? $post->extension->image->photos;
        if (isset($photos)) {
            foreach ($photos as $photo) {
                $target = $path .
                    '/weverse_' . $post->postId . '_' . $photo->photoId . '.' .
                    pathinfo($photo->url,PATHINFO_EXTENSION);
                if (file_exists($target)) {
                    $success[] = $target;
                    continue;
                }

                $description  = $post->shareUrl . "\n";
                $description .= date('Y-m-d H:i:s', $post->publishedAt / 1000) . "\n";
                $description .= $post->body;

                $ret = $this->download(
                    $photo->url,
                    $target,
                    $description
                );
                if ($ret) {
                    $success[] = $target;
                }
            }
        }
        return $success;
    }

    /**
     * Download attachment video
     * @param object $post
     * @param string $path
     * @return array
     * @throws WeverseException
     */
    public function video(object $post, string $path) : array
    {
        $success = [];
        if (isset($post->attachment->video)) foreach ($post->attachment->video as $video) {
            $video = $this->contentVideo($video->videoId, $video->uploadInfo->videoId);
            $url = parse_url($video->source);
            $target = $path . '/weverse_' . $post->postId . '_' . $video->id . '.' .
                pathinfo($url['path'], PATHINFO_EXTENSION);
            if (file_exists($target)) {
                continue;
            }

            $ret = $this->download(
                $video->source,
                $target
            );

            if ($ret) {
                $success[] = $target;
            }
        }
        return $success;
    }

    /**
     * Get Live List
     * @param string $communityId
     * @return array
     * @throws WeverseException
     */
    public function liveTapPosts(string $communityId) : array
    {
        $json = $this->globalAPI(
            '/post/v1.0/community-' . $communityId . '/liveTabPosts?fieldSet=postsV1&' .
            $this->baseParam()
        );
        return array_reverse($json->data);
    }

    /**
     * @param object $video
     * @param string $path
     * @return array
     * @throws ClientException|TransportException
     * @throws WeverseException
     */
    public function stream(object $video, string $path) : array
    {
        // stream video key
        $json = $this->globalAPI(
            '/video/v1.0/vod/' . $video->videoId . '/inKey?preview=false&' . $this->baseParam(),
            'POST'
        );
        $inKey = $json->inKey;

        // get stream info
        $client = new CurlHttpClient();
        $response  = $client->request(
            'GET',
            'https://global.apis.naver.com/rmcnmv/rmcnmv/vod/play/v2.0/' . $video->infraVideoId .
            '?key=' . $inKey
        );

        try {
            $json = json_decode($response->getContent());
        } catch (Throwable $e) {
            throw new WeverseException($e->getMessage(), $e->getCode());
        }

        $streams = $json->streams[0];
        $key = $streams->keys[0]->name . '=' . $streams->keys[0]->value;
        $max_bitrate = 0;
        $highest = null;
        foreach ($streams->videos as $stream) {
            $bitrate = $stream->bitrate->video;
            if ($bitrate > $max_bitrate) {
                $highest = $stream;
                $max_bitrate = $bitrate;
            }
        }

        // download m3u8
        try {
            $client = new CurlHttpClient();
            $response  = $client->request(
                'GET',
                $highest->source . '?' . $key
            );
        } catch (Throwable $e) {
            throw new WeverseException($e->getMessage(), $e->getCode());
        }
        $host = dirname($highest->source);
        try {
            $m3u8 = $response->getContent();
            $m3u8 = preg_replace('/(.*)\.ts/', $host . '/$1.ts?' . $key, $m3u8);
        } catch (Throwable $e) {
            throw new WeverseException($e->getMessage(), $e->getCode());
        }

        $fp = fopen($path . '/' . basename($highest->source), 'w');
        fwrite($fp, $m3u8);
        fclose($fp);

        return [$highest->source, $key];
    }

    /**
     * get content video info
     * @param string $videoId
     * @param string $uploadId
     * @return object|bool
     * @throws ClientException|TransportException
     * @throws WeverseException
     */
    private function contentVideo(string $videoId, string $uploadId) : object|bool
    {
        // content video key
        $cvideo = $this->globalAPI(
            '/cvideo/v1.0/cvideo-' . $videoId . '/inKey/?videoId=' . $videoId . '&' .
            $this->baseParam()
        );

        // content video info
        try {
            $client = new CurlHttpClient();
            $response  = $client->request(
                'GET',
                'https://global.apis.naver.com/rmcnmv/rmcnmv/'.
                '/vod/play/v2.0/' . $uploadId . '?key=' . $cvideo->inKey . '&sid=' . $cvideo->serviceId
            );
            $json = json_decode($response->getContent());
        } catch (Throwable $e) {
            throw new WeverseException($e->getMessage(), $e->getCode());
        }

        // find best quality
        foreach ($json->videos->list as $video) {
            if (!isset($hq) || $video->bitrate->video >= $hq->bitrate->video) {
                $hq = $video;
            }
        }

        return $hq ?? false;
    }

    /**
     * Download Content media
     * @param string $source
     * @param string $target
     * @param string $description
     * @return bool
     * @throws ClientException|TransportException
     * @throws WeverseException
     */
    private function download(string $source, string $target, string $description = '') : bool
    {
        try {
            $client = new CurlHttpClient();
            $response = $client->request(
                'GET',
                $source
            );
            $content = $response->getContent();
        } catch (Throwable $e) {
            throw new WeverseException($e->getMessage(), $e->getCode());
        }

        $tmp_file = sys_get_temp_dir() . '/' . basename($target);

        // description 추가
        if ($description) {
            try {
                $data = new PelDataWindow($content);
                if (!PelJpeg::isValid($data)) {
                    return false;
                }
                $jpeg = new PelJpeg();
                $jpeg->load($data);

                // get exif and tiff
                $exif = $jpeg->getExif();
                if ($exif == null) {
                    $exif = new PelExif();
                    $jpeg->setExif($exif);

                    $tiff = new PelTiff();
                    $exif->setTiff($tiff);
                } else {
                    $tiff = $exif->getTiff();
                }

                // get ifd0
                $ifd0 = $tiff->getIfd();
                if ($ifd0 == null) {
                    $ifd0 = new PelIfd(PelIfd::IFD0);
                    $tiff->setIfd($ifd0);
                }

                // set description
                $desc = $ifd0->getEntry(PelTag::IMAGE_DESCRIPTION);

                if ($desc == null) {
                    $desc = new PelEntryAscii(PelTag::IMAGE_DESCRIPTION, trim($description));
                    $ifd0->addEntry($desc);
                } else {
                    $desc->setValue(trim($description));
                }
                $jpeg->saveFile($tmp_file);
            } catch (PelException $e) {
                throw new WeverseException($e->getMessage(), $e->getCode());
            }
        } else {
            // 파일 생성
            $fp = fopen($tmp_file, 'w');
            if ($fp) {
                fwrite($fp, $content);
                fclose($fp);
            } else {
                throw new WeverseException('Can\'t create temp file');
            }
        }

        if (!file_exists($tmp_file)) {
            throw new WeverseException('Can\'t create temp file');
        }

        // 실제 폴더로 이동
        return rename($tmp_file, $target);
    }

    /**
     * @return string
     */
    private function baseParam() : string
    {
        return 'appId=be4d79eb8fc7bd008ee82c8ec4ff6fd4&language=ko&platform=WEB&wpf=pc';
    }

    /**
     * @param string $url
     * @return string
     */
    private function createWMD(string $url) : string
    {
        $wmsgpad = time()*1000;
        $wmd = base64_encode(hash_hmac('sha1', $url . $wmsgpad, self::DEC_KEY, true));
        $wmd = urlencode($wmd);

        return '&wmsgpad=' . $wmsgpad . '&wmd=' . $wmd;
    }

    /**
     * @param string $url
     * @param string $method
     * @return object
     * @throws ClientException|TransportException
     * @throws WeverseException
     */
    private function globalAPI(string $url, string $method = 'GET') : object
    {
        $final_url = self::API_URL . $url . $this->createWMD($url);

        try {
            $client = new CurlHttpClient();
            $response = $client->request(
                $method,
                $final_url,
                [
                    'headers' => [
                        'authorization: Bearer ' . $this->access_token,
                        'referer: https://www.weverse.io/'
                    ]
                ]
            );
            $content = $response->getContent();
        } catch (Throwable $e) {
            throw new WeverseException($e->getMessage(), $e->getCode());
        }

        return json_decode($content);
    }

}