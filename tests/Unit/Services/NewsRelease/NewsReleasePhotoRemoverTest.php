<?php

declare(strict_types=1);

use UAMSWebAetherPosts\Services\NewsRelease\NewsReleasePhotoRemover;

covers(NewsReleasePhotoRemover::class);

/**
 * A release's PDF document, as the template lays it out around the text.
 *
 * @param  string  $text  The HTML of the release's text
 * @return string The whole document
 */
function releasePdfDocument(string $text): string
{
    return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Café</title></head><body><header><img class="pdf-generator-logo" src="/logo.svg" alt="UAMS"></header>'
        .'<div class="pdf-generator-entry-content">'.$text.'</div>'
        .'<footer><img src="/seal.png" alt="Seal"><p class="end-marker">###</p></footer></body></html>';
}

it('leaves a photo out, with its caption and the space around it', function (string $text, string $printed): void {
    expect(new NewsReleasePhotoRemover()->remove(releasePdfDocument($text)))->toBe(releasePdfDocument($printed));
})->with([
    'an image block with a caption' => [
        '<p>Before “it”.</p><figure class="alignleft"><picture><source srcset="/a.webp"><img src="/a.jpg" alt="A nurse"></picture> <figcaption><span class="caption-text">A caption</span></figcaption></figure><p>After.</p>',
        '<p>Before “it”.</p><p>After.</p>',
    ],
    'an image block with no caption' => [
        '<p>Before.</p><figure><img src="/a.jpg" alt="A nurse"></figure><p>After.</p>',
        '<p>Before.</p><p>After.</p>',
    ],
    'an image inside running text' => [
        '<p>Before <img src="/a.jpg" alt="A nurse">after.</p>',
        '<p>Before after.</p>',
    ],
    'an image alone in a paragraph' => [
        "<p>Before.</p><p><a href=\"/a.jpg\"><img src=\"/a.jpg\" alt=\"A nurse\"></a>\u{A0}<!-- x --><br></p><p>After.</p>",
        '<p>Before.</p><p>After.</p>',
    ],
    'several images in one block' => [
        '<figure><img src="/a.jpg" alt=""><img src="/b.jpg" alt=""><figcaption>Both</figcaption></figure><p>After.</p>',
        '<p>After.</p>',
    ],
    'a gallery' => [
        '<p>Before.</p><aside class="gallery-set"><h2>Image Gallery</h2><ul><li><button><img src="/a.jpg" alt="A"></button><figcaption>One</figcaption></li></ul><figure><img alt=""></figure></aside><p>After.</p>',
        '<p>Before.</p><p>After.</p>',
    ],
    'an image on a line of its own, first' => ['<p><img src="/a.jpg" alt=""> <br>After.</p>', '<p> After.</p>'],
    'an image on a line of its own, later' => ['<p>Before.<br><img src="/a.jpg" alt=""><br>After.</p>', '<p>Before.<br>After.</p>'],
    'an image that ends a line' => ['<p>Before <img src="/a.jpg" alt=""><br>after.</p>', '<p>Before <br>after.</p>'],
    'an image that starts a line' => ['<p>Before<br><img src="/a.jpg" alt="">after.</p>', '<p>Before<br>after.</p>'],
    'the only text of a release' => ['<figure><img src="/a.jpg" alt=""></figure>', ''],
]);

it('keeps what stands beside a photo', function (string $text, string $printed): void {
    expect(new NewsReleasePhotoRemover()->remove(releasePdfDocument($text)))->toBe(releasePdfDocument($printed));
})->with([
    'the cells of a table' => [
        '<figure><table><tbody><tr><td><img src="/a.jpg" alt=""></td><th><p><img src="/b.jpg" alt=""></p></th><td>Text</td></tr></tbody></table><figcaption>A table</figcaption></figure>',
        '<figure><table><tbody><tr><td></td><th></th><td>Text</td></tr></tbody></table><figcaption>A table</figcaption></figure>',
    ],
    'a player in the same block' => [
        '<figure><img src="/a.jpg" alt=""><audio src="/a.mp3"></audio><figcaption>Listen</figcaption></figure>',
        '<figure><audio src="/a.mp3"></audio><figcaption>Listen</figcaption></figure>',
    ],
    'a player inside another element of the block' => [
        '<figure><img src="/a.jpg" alt=""><div><iframe src="/v"></iframe></div><figcaption>Watch</figcaption></figure>',
        '<figure><div><iframe src="/v"></iframe></div><figcaption>Watch</figcaption></figure>',
    ],
    'the text of an element around it' => [
        '<div><h2>Heading</h2><figure><img src="/a.jpg" alt=""></figure></div>',
        '<div><h2>Heading</h2></div>',
    ],
]);

it('gives back a document as it was when its text holds no photo', function (string $html): void {
    expect(new NewsReleasePhotoRemover()->remove($html))->toBe($html);
})->with([
    'a release with no image' => [releasePdfDocument('<p class=plain>Only text.<br/></p>')],
    'a template that does not mark the text' => ['<div><img src="/a.jpg" alt=""></div>'],
    'an empty document' => [''],
]);
