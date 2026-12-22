<?php
/***************************************************************
 *  Copyright notice
 *
 *  (c) 2019 Dirk Meinke <typo3@die-netzwerkstatt.de>, die NetzWerkstatt GmbH & Co. KG
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

namespace Nwsnet\NwsMunicipalStatutes\Dom;

use SimpleHtmlDom\simple_html_dom_node;

use function SimpleHtmlDom\str_get_html;

/**
 * Converter for delivering content items by SimpleHtmlDom
 *
 * @package    SimpleHtmlDom
 * @subpackage nws_municipal_statutes
 *
 */
class Converter
{
    /**
     * Parses a html content and returns a formatted content item as an array
     *
     * @param $html
     * @return array $content
     */
    public function getContentArray($html): array
    {
        if (!function_exists('SimpleHtmlDom\str_get_html')) {
            require_once __DIR__.'/SimpleHtmlDom.php';
        }
        $content = array();
        $dom = str_get_html($html);

        foreach ($dom->find('nav a') as $element) {
            $section = str_replace('#', '', $element->href);
            $name = $element->plaintext;
            $content['nav'][] = array('name' => $name, 'section' => $section);
        }

        $newFormatWrapper = $dom->find('.tsa-id-kr-legalnorm-content-wrapper', 0);
        if (!empty($newFormatWrapper)) {
            $this->parseNewFormatContent($newFormatWrapper, $content);
        } else {
            $this->parseOldFormatContent($dom, $content);
        }

        return $content;
    }

    /**
     * Neues HTML-Format (tsa-id-kr): Sektions-ID im id-Attribut, h2 als direktes Kind, Inhalt in level-0 div
     */
    protected function parseNewFormatContent(simple_html_dom_node $wrapper, array &$content): void
    {
        // The new format has no <nav> element, the navigation is built from the sections
        $buildNavigation = empty($content['nav']);
        foreach ($wrapper->find('.tsa-id-kr-legalnorm-content-part-wrapper') as $element) {
            $sectionId = $element->getAttribute('id') ?? '';
            $h2 = $this->findSectionHeader($element);

            $header = '';
            $elementContent = '';

            if (!empty($h2)) {
                $header = [
                    'section' => $sectionId,
                    'headline' => $h2->plaintext,
                ];
                if ($buildNavigation && $sectionId !== '') {
                    $content['nav'][] = [
                        'name' => trim(preg_replace('/\s+/u', ' ', html_entity_decode($h2->plaintext))),
                        'section' => $sectionId,
                    ];
                }
                $contentDiv = $element->find('.tsa-id-kr-legalnorm-content-inner-div', 0);
                if (!empty($contentDiv)) {
                    $contentDiv = $this->setTag('h2', 'h4', $contentDiv);
                    $elementContent = $contentDiv->innertext;
                }
            } else {
                $elementContent = $element->innertext;
                // Sections without heading (e.g. "eingangsformel") can be a target of the navigation
                if ($sectionId !== '') {
                    $elementContent = '<a id="'.htmlspecialchars($sectionId, ENT_QUOTES).'"></a>'.$elementContent;
                }
            }

            $content['elements'][] = ['header' => $header, 'content' => $elementContent];
        }
    }

    /**
     * Returns the heading of a section in the new format. It is the first child with the class
     * "tsa-id-kr-legalnorm-header-element" and can be a h2 or a h3 (e.g. "§ 1" before the first part).
     *
     * @param simple_html_dom_node $element
     * @return simple_html_dom_node|null
     */
    protected function findSectionHeader(simple_html_dom_node $element): ?simple_html_dom_node
    {
        $firstChild = $element->children(0);
        if (!empty($firstChild)
            && in_array($firstChild->tag, ['h2', 'h3'], true)
            && strpos((string)$firstChild->getAttribute('class'), 'tsa-id-kr-legalnorm-header-element') !== false
        ) {
            return $firstChild;
        }
        $h2 = $element->find('h2', 0);

        return !empty($h2) ? $h2 : null;
    }

    /**
     * Altes HTML-Format: sectionwrapper mit verschachtelten header/section Elementen und footer
     */
    protected function parseOldFormatContent($dom, array &$content): void
    {
        foreach ($dom->find('.sectionwrapper section[class]') as $elements) {
            $header = $this->findFirstChildNode('header', $elements);
            $section = $this->findFirstChildNode('section', $elements);
            if (!empty($header)) {
                $data['section'] = $this->getChildNodesData(
                    'a',
                    array(
                        'getAttribute' => 'href',
                        'remove' => '#',
                    ),
                    $header
                );
                $data['headline'] = $this->getChildNodesData(
                    'a',
                    array(
                        'plaintext' => 'href',
                    ),
                    $header
                );
                $header = $data;
            }
            if (!empty($section)) {
                $section = $this->setTag('h2', 'h4', $section);
            }
            $content['elements'][] = array('header' => $header, 'content' => $section->innertext ?? '');
        }
        foreach ($dom->find('footer') as $element) {
            $cleaned = $element->innertext ?? '';
            while (preg_match('/<section\b[^>]*>.*?<\/section>/is', $cleaned)) {
                $cleaned = preg_replace('/<section\b[^>]*>.*?<\/section>/is', '', $cleaned);
            }
            $cleaned = preg_replace('/<\/?section[^>]*>/i', '', $cleaned);
            $content['elements'][] = array('header' => '', 'content' => $cleaned);
        }
    }

    /**
     * Change the tag element of all nodes
     *
     * @param string $tag
     * @param string $tagReplace
     * @param simple_html_dom_node $node
     * @return simple_html_dom_node
     */
    protected function setTag(string $tag, string $tagReplace, simple_html_dom_node $node): simple_html_dom_node
    {
        /**
         * @var string $key
         * @var simple_html_dom_node $e
         */
        foreach ($node->children as $key => $e) {
            if ($e->tag == $tag) {
                $e->tag = $tagReplace;
            }
            if ($e->hasChildNodes()) {
                $node->children[$key] = $this->setTag($tag, $tagReplace, $e);
            }
        }

        return $node;
    }

    /**
     * Finds the first node of the dom element
     *
     * @param string $tag
     * @param simple_html_dom_node $node
     * @return bool|simple_html_dom_node
     */
    protected function findFirstChildNode(string $tag, simple_html_dom_node $node)
    {
        /**
         * @var string $key
         * @var simple_html_dom_node $e
         */
        foreach ($node->children as $e) {
            if ($e->tag == $tag) {
                return $e;
            } else {
                if ($e->hasChildNodes()) {
                    $this->findFirstChildNode($tag, $e);
                }
            }
        }

        return false;
    }

    /**
     * Gets attributes and manipulates the content
     *
     * @param string $tag to the searching tag
     * @param array $filter filter for fetching attributes and possible conversions
     * Example: array(
     *        'getAttribute' => 'href',
     *        'remove' => '#'
     * )
     * @param simple_html_dom_node $node
     * @return bool|mixed|string
     */
    protected function getChildNodesData(string $tag, array $filter, simple_html_dom_node $node)
    {
        $data = '';
        /** @var simple_html_dom_node $e */
        foreach ($node->children as $e) {
            if ($e->tag == $tag) {
                foreach ($filter as $typ => $value) {
                    switch ($typ) {
                        case 'getAttribute':
                            $data = $e->getAttribute($value);
                            break;
                        case 'remove':
                            $data = str_replace($value, '', $data);
                            break;
                        case 'plaintext':
                            $data = $e->plaintext;
                    }
                }

                return $data;
            } else {
                if ($e->hasChildNodes()) {
                    $data = $this->getChildNodesData($tag, $filter, $e);
                }
            }
        }

        return $data;
    }
}