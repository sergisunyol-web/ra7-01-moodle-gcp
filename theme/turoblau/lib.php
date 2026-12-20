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
 * Funcions del tema Turó Blau.
 *
 * @package    theme_turoblau
 * @copyright  2026 Sergi [COGNOMS]
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Variables SCSS que s'afegeixen abans de tot: els colors del centre.
 *
 * Moodle crida primer la funció equivalent de Boost i després aquesta.
 *
 * @param theme_config $theme L'objecte de configuració del tema.
 * @return string
 */
function theme_turoblau_get_pre_scss($theme) {
    return "\$primary: #1E5AA8;\n\$turoblau-accent: #F2A900;\n";
}

/**
 * SCSS principal: el preset per defecte de Boost més les regles pròpies del tema.
 *
 * @param theme_config $theme L'objecte de configuració del tema.
 * @return string
 */
function theme_turoblau_get_main_scss_content($theme) {
    global $CFG;

    $scss = file_get_contents($CFG->dirroot . '/theme/boost/scss/preset/default.scss');
    $scss .= "\n" . file_get_contents($CFG->dirroot . '/theme/turoblau/scss/turoblau.scss');

    return $scss;
}
