<?php

/**
 * LiteMage
 * @package   LiteSpeed_LiteMage
 * @copyright  Copyright (c) LiteSpeed Technologies, Inc. All rights reserved. (https://www.litespeedtech.com)
 * @license     https://opensource.org/licenses/GPL-3.0
 */

namespace Litespeed\Litemage\Observer;

class LayoutRenderElement implements \Magento\Framework\Event\ObserverInterface
{

    /**
     * @var \Litespeed\Litemage\Model\CacheControl
     */
    protected $litemageCache;

    /**
     * @var \Litespeed\Litemage\Helper\Data
     */
    protected $helper;
    private $_injectBlocks = [];

    /**
     *
     * @param \Litespeed\Litemage\Model\CacheControl $litemageCache
     * @param \Litespeed\Litemage\Helper\Data $helper
     */
    public function __construct(
            \Litespeed\Litemage\Model\CacheControl $litemageCache,
            \Litespeed\Litemage\Helper\Data $helper
    )
    {
        $this->litemageCache = $litemageCache;
        $this->helper = $helper;
        //$this->_injectBlocks = ['footer'];
    }

    /**
     * Replace the output of the block, containing ttl attribute, with ESI tag
     */
    protected function _replaceEsi($blockName,
                                   \Magento\Framework\View\Layout $layout,
                                   $access,
                                   $transport)
    {
        $handles = $layout->getUpdate()->getHandles();

        $url = $this->litemageCache->getEsiUrl($handles, $blockName);

        $cacheTags = '';
        $tags = $this->litemageCache->getElementCacheTags($layout, $blockName);
        if (!empty($tags)) {
            $cacheTags = ' cache-tag="' . $this->escapeAttribute(implode(',', $tags)) . '"';
        }

        // ESI honors vary (public and private), matching the ESI response's
        // X-LiteSpeed-Cache-Control. LSWS looks a fragment up by this tag and
        // stores it by the response header, so the two must use the same vary.
        $uri = sprintf('<esi:include src="%s"%s cache-control="%s"/>',
                       $this->escapeAttribute($url),
                       $cacheTags,
                       $this->escapeAttribute($access));

        $this->litemageCache->setEsiOn(true);
        $output = $uri; // discard original output

        if ($this->helper->debugEnabled()) {
            $this->helper->debugLog('replace esi ; ' . $uri);
            $output = '<!--litemage_esi start ' . $this->escapeComment($blockName) . '-->' . $uri . '<!-- litemage_esi end -->';
        }
        $transport->setData('output', $output);
    }

    protected function escapeAttribute($value)
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    protected function escapeComment($value)
    {
        return str_replace(['--', '<', '>'], '', (string)$value);
    }

    /**
     * Add comment cache containers to private blocks
     * Blocks are wrapped only if page is cacheable
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        if (!$this->litemageCache->canInjectEsi()) {
            return;
        }

        $event = $observer->getEvent();
        /** @var \Magento\Framework\View\Layout $layout */
        $layout = $event->getLayout();
        $name = $event->getElementName();

        if (in_array($name, $this->_injectBlocks)) {
            $this->_replaceEsi($name, $layout, 'public', $event->getTransport());
        } else {
            /** @var \Magento\Framework\View\Element\AbstractBlock $block */
            $block = $layout->getBlock($name);

            if ($block instanceof \Magento\Framework\View\Element\AbstractBlock) {
                $blockTtl = $block->getTtl();
                if (isset($blockTtl)) {
                    // litemage extended feature: use negative ttl to mark private cached ttl
                    $access = ($blockTtl > 0) ? 'public' : 'private';
                    $this->_replaceEsi($name, $layout, $access, $event->getTransport());
                }
            }
        }
    }

}
