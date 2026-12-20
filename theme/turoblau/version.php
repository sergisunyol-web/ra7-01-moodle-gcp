<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Versió del tema Turó Blau (tema fill de Boost).
 *
 * @package    theme_turoblau
 * @copyright  2026 Sergi [COGNOMS]
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->version   = 2026122000;        // Data de la versió del tema (AAAAMMDDXX).
$plugin->requires  = 2026100500;        // Moodle 5.3 (versió 2026100500.00, etiqueta v5.3.0).
$plugin->component = 'theme_turoblau';
$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '1.0';
$plugin->dependencies = [
    'theme_boost' => 2026100500,        // Boost de Moodle 5.3.
];
