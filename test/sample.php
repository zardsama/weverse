<?php

namespace zardsama\weverse;

require_once '../vendor/autoload.php';

try {
    $weverse = new WeverseAPI(
        'user email',
        'user password'
    );

    $posts = $weverse->artistTabPost('47');
    foreach ($posts as $post) {
        print_r($post);
        exit;
    }
} catch (WeverseException $e) {
    exit($e->getMessage());
}