<?php
/**
 * The template for displaying product category
 *
 * This template can be overridden by copying it to yourtheme/food-store
 *
 * @package FoodStore/Templates
 * @version 1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

$exclude_categories = wfs_get_exclude_categories();

$category_args = array(
  'taxonomy'    => 'product_cat',
  'hide_empty'  => true,
  'include'     => $category_ids,
);

$category_args = apply_filters( 'wfs_categories',  $category_args );
$get_categories = get_terms( $category_args );

// Exclude categories here instead of a NOT IN query. Like get_terms(), skip it when specific categories are included.
if ( is_array( $get_categories ) && empty( $category_args['include'] ) && ! empty( $exclude_categories ) ) {
  $exclude_categories = array_map( 'absint', $exclude_categories );
  $get_categories     = array_values( array_filter( $get_categories, function( $category ) use ( $exclude_categories ) {
    return ! in_array( $category->term_id, $exclude_categories, true );
  } ) );
}

if ( $get_categories ) {
  
  wfs_category_start();

  foreach ( $get_categories as $category ) {

    wfs_get_template(
      'content-wfs-category.php',
      array(
        'category' => $category,
      )
    );
    
  }
  wfs_category_end();
}