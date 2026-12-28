<?php
namespace Dusk\Connect\Vendor\enshrined\svgSanitize\data;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class AttributeInterface
 *
 * @package Dusk\Connect\Vendor\enshrined\svgSanitize\data
 */
interface AttributeInterface
{

    /**
     * Returns an array of attributes
     *
     * @return array
     */
    public static function getAttributes();
}
