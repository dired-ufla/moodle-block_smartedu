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
* Quizz page for the block_smartedu plugin.
*
* @package   block_smartedu
* @copyright 2025, Paulo Júnior <pauloa.junior@ufla.br>
* @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
*/


use block_smartedu\content_generator;
use block_smartedu\ai_cache;
use block_smartedu\forum_reader;

require_once(__DIR__ . '/../../config.php');

\require_login();

$forumid = required_param('forumid', PARAM_INT);
$forumtype = required_param('forumtype', PARAM_TEXT);
$summary_type = required_param('summarytype', PARAM_TEXT);

$validsummarytypes = ['simple', 'detailed', 'none'];
if (!in_array($summary_type, $validsummarytypes, true)) {
    $summary_type = 'simple';
}

try {

    $data_template = [
        'has_error' => false,
        'discussions' => [],
        'no_content_generated' => false,
    ];

    // Retrieve the course module for the given resource ID.
    if (!$cm = get_coursemodule_from_id('forum', $forumid)) {
        throw new \Exception(get_string('resourcenotfound', 'block_smartedu'));
    } 
        
    $context = context_module::instance($cm->id);
    $PAGE->set_context($context); 
        $course = get_course($cm->course);
    
    require_login($course, true, $cm);

    $PAGE->set_url(new moodle_url('/blocks/smartedu/forum.php', [
        'forumid' => $forumid, 
        'forumtype' => $forumtype,
        'summarytype' => $summary_type,
    ]));
    
    $PAGE->set_title(get_string('pluginname', 'block_smartedu'));
    $PAGE->set_heading($course->fullname); 

    $discussions = forum_reader::block_smartedu_read($forumid, $forumtype);
    $json_discussions = json_encode($discussions->discussions, JSON_UNESCAPED_UNICODE);

    // Retrieve API key and AI provider configuration.
    $api_key = get_config('block_smartedu', 'apikey');
    $ai_provider = get_config('block_smartedu', 'aiprovider');
    $ai_model = get_config('block_smartedu', 'aimodel');
    $api_url = get_config('block_smartedu', 'apiurl');
    $enablecache = get_config('block_smartedu', 'enablecache');

    if ($summary_type !== 'none') {
        $cg = new content_generator($ai_provider, $ai_model, $api_url, $api_key, $enablecache);

        $prompt = get_string('prompt:forum', 'block_smartedu', $json_discussions);
        $response = $cg->block_smartedu_generate($prompt, true);

        $data = json_decode((string)($response ?? ''));

        if (json_last_error() === JSON_ERROR_NONE && !empty($data->summaries) && is_array($data->summaries)) {
            foreach ($data->summaries as $item) {
                $name = trim((string)($item->name ?? ''));
                $content = trim((string)($item->content ?? ''));

                if ($name === '' || $content === '') {
                    continue;
                }

                $data_template['discussions'][] = [
                    'name' => $name,
                    'content' => $content,
                ];
            }
        }
    }

    if (empty($data_template['discussions'])) {
        $data_template['no_content_generated'] = true;
        $data_template['no_content_message'] = get_string('nocontentgenerated', 'block_smartedu');
    }


} catch (Exception $e) {
    $has_error = true;
    $error_message = $e->getMessage();
    $data_template['has_error'] = true;
    $data_template['error_message'] = $error_message;
}

// Output the page.
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_smartedu/forum', $data_template);
echo $OUTPUT->footer();