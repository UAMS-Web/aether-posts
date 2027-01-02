<?php

declare(strict_types=1);

namespace UAMSWebAetherPosts\Services\NewsRelease;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Leaves the photos of a news release's text out of the HTML its PDF is printed from.
 *
 * The release PDFs of the news site hold no photos, only the logo at the top (#260). A photo
 * goes with its caption and with the elements that held nothing else, so no gap is left. The
 * release's text is the `pdf-generator-entry-content` element of the PDF template; what the
 * template prints around it, the logo included, stays.
 */
final class NewsReleasePhotoRemover
{
    /**
     * The element of the PDF template that holds the release's text.
     */
    private const string TEXT = '.pdf-generator-entry-content';

    /**
     * What prints something of its own, so an element that holds one is not empty.
     */
    private const string PRINTS = 'img, svg, audio, video, iframe, object, embed, canvas, input, hr';

    /**
     * Remove the photos of the release's text from a page.
     *
     * @param  string  $html  The HTML document the PDF is printed from
     * @return string The document without them, or as given when its text has none
     */
    public function remove(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        // A gallery is photos only, with a heading and a viewer that are about them
        $photos = [...$document->querySelectorAll(self::TEXT.' :is(.gallery-set, img)')];

        if ($photos === []) {
            return $html;
        }

        foreach ($photos as $photo) {
            $this->removePhoto($photo);
        }

        return $document->saveHtml();
    }

    /**
     * Remove a photo, and each element around it that holds nothing else.
     *
     * @param  Element  $photo  The image, or the gallery
     */
    private function removePhoto(Element $photo): void
    {
        $removed = $photo;
        $around = $photo->parentElement;

        // An emptied table cell stays, so that the other cells keep their columns
        while ($around instanceof Element && ! $around->matches(self::TEXT.', td, th') && $this->holdsOnly($around, $removed)) {
            $removed = $around;
            $around = $around->parentElement;
        }

        // A line break that ended the photo's own line would leave a blank line
        $next = $this->sibling($removed, 'nextSibling');
        $previous = $this->sibling($removed, 'previousSibling');
        if ($next instanceof Element && $this->isLineBreak($next) && (! $previous instanceof Node || $this->isLineBreak($previous))) {
            $next->remove();
        }

        $removed->remove();
    }

    /**
     * Tell whether an element prints nothing but one element in it, and that one's caption.
     *
     * @param  Element  $around  The element
     * @param  Element  $held  The element in it
     * @return bool True when it prints nothing else
     */
    private function holdsOnly(Element $around, Element $held): bool
    {
        foreach ($around->childNodes as $child) {
            if ($child === $held || ($child instanceof Element && $child->matches('figure > figcaption'))) {
                continue;
            }

            if ($this->hasText($child) || ($child instanceof Element && ($child->matches(self::PRINTS) || $child->querySelector(self::PRINTS) instanceof Element))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Find the next or the previous node that prints something, or that breaks the line.
     *
     * @param  Node  $node  The node to start from
     * @param  'nextSibling'|'previousSibling'  $direction  The way to look
     * @return Node|null The node, or null when there is none
     */
    private function sibling(Node $node, string $direction): ?Node
    {
        do {
            $node = $node->{$direction};
        } while ($node instanceof Node && ! $node instanceof Element && ! $this->hasText($node));

        return $node;
    }

    /**
     * Tell whether a node is a line break.
     *
     * @param  Node|null  $node  The node
     * @return bool True when it is
     */
    private function isLineBreak(?Node $node): bool
    {
        return $node instanceof Element && $node->localName === 'br';
    }

    /**
     * Tell whether a node has text that prints, which a space, a hard space or a comment is not.
     *
     * @param  Node  $node  The node
     * @return bool True when it has
     */
    private function hasText(Node $node): bool
    {
        return ($node instanceof Text || $node instanceof Element) && preg_match('/\S/u', (string) $node->textContent) === 1;
    }
}
