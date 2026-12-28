<?php
namespace Dusk\Connect\Vendor\enshrined\svgSanitize\data;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Interface TagInterface
 *
 * @package Dusk\Connect\Vendor\enshrined\svgSanitize\tags
 */
interface TagInterface
{

    /**
     * Returns an array of tags
     *
     * @return array
     */
    public static function getTags();

}