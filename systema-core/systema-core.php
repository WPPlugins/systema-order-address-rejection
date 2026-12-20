<?php
/**
 * Systema Core — Backward-compat shim.
 *
 * Pre-2.0 plugins required this file directly:
 *     require_once __DIR__ . '/systema-core/systema-core.php';
 *
 * From 2.0 onward, the canonical entry point is bootstrap.php:
 *     require_once __DIR__ . '/systema-core/bootstrap.php';
 *
 * This shim preserves the old import path so v1.x plugins keep working
 * after the refactor. Update plugin main files to require bootstrap.php
 * directly when convenient — both paths produce identical behavior.
 *
 * @package Systema_Core
 * @since   2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/bootstrap.php';
