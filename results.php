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


use block_smartedu\text_extractor;
use block_smartedu\content_generator;
use block_smartedu\resource_reader;
use block_smartedu\ai_cache;

require_once(__DIR__ . '/../../config.php');

\require_login();


// Set up the page URL and title.
$resourceid = required_param('resourceid', PARAM_INT);
$resourcetype = required_param('resourcetype', PARAM_TEXT);
$summary_type = required_param('summarytype', PARAM_TEXT);
$questions_number = required_param('nquestions', PARAM_INT);
$generatestudyguide = required_param('generatestudyguide', PARAM_INT);
$generatemindmap = required_param('generatemindmap', PARAM_INT);
$replycontentlanguage = optional_param('replycontentlanguage', 0, PARAM_INT);

$validsummarytypes = ['simple', 'detailed', 'none'];
if (!in_array($summary_type, $validsummarytypes, true)) {
    $summary_type = 'simple';
}

if ($resourcetype != 'resource' && $resourcetype != 'url') {
    throw new \Exception(get_string('resourcenotfound', 'block_smartedu'));
}

if (!$cm = get_coursemodule_from_id($resourcetype, $resourceid)) {
    throw new \Exception(get_string('resourcenotfound', 'block_smartedu'));
} 
    
// Retrieve the resource record from the database.
$context = context_module::instance($cm->id);
$course = get_course($cm->course);
$PAGE->set_context(context_course::instance($course->id)); // Define o contexto como o curso.

require_login($course, true, $cm);

// Ensure the user has the capability to view the resource.
require_capability('mod/resource:view', $context);
$PAGE->requires->js_call_amd('block_smartedu/results', 'init');

$PAGE->set_url(new moodle_url('/blocks/smartedu/results.php', [
    'resourceid' => $resourceid,
    'resourcetype' => $resourcetype,
    'summarytype' => $summary_type,
    'nquestions' => $questions_number,
    'generatestudyguide' => $generatestudyguide,
    'generatemindmap' => $generatemindmap,
    'replycontentlanguage' => $replycontentlanguage,
]));

$PAGE->set_title(get_string('pluginname', 'block_smartedu'));
$PAGE->set_heading($course->fullname); // Define o título do cabeçalho como o nome do curso.


$has_error = false;
$error_message = '';
$data_template = [
    'has_summary' => false,
    'summary' => '',
    'has_studyguide' => false,
    'study_script' => '',
    'has_mindmap' => false,
    'has_questions' => false,
    'questions' => [],
];

try {
    $class_title = '';

    if ($resourcetype == 'resource') {
        // Read the resource file.
        $res = resource_reader::block_smartedu_read($resourceid);
        $filename = $res->file->get_filename();

        // Create a temporary directory for the file.
        $tempdir = make_request_directory('block_smartedu');
        $fullpath = $tempdir . '/' . $filename;

        // Copy the resource content to a temporary file.
        $res->file->copy_content_to($fullpath);

        $class_title = $res->name;
    } else {
        // Retrieve the resource record from the database.
        $url = $DB->get_record('url', array('id'=>$cm->instance), '*', MUST_EXIST);
        $external_url = $url->externalurl;
        $class_title = $url->name;

        if (preg_match('#^(https://docs\.google\.com/[^/]+/d/[^/]+)#', $external_url, $matches)) {
           $external_url = $matches[1];
        }
        
        // Read the resource file.
        $pdf_content = file_get_contents("$external_url/export/pdf");
        if ($pdf_content === false) {
            throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu'));
        }

        // Create a temporary directory for the file.
        $tempdir = make_request_directory('block_smartedu');
        $filename = 'file_' . time() . '.pdf';
        $fullpath = $tempdir . '/' . $filename;
        
        // Copy the resource content to a temporary file.
        file_put_contents($fullpath, $pdf_content);
    }

    // Extract text content from the resource file.
    $content = text_extractor::block_smartedu_convert_to_text($fullpath);

    if ($content == "") {
        throw new \Exception(get_string('resourcenotprocessable', 'block_smartedu'));
    }

    // Retrieve API key and AI provider configuration.
    $api_key = get_config('block_smartedu', 'apikey');
    $ai_provider = get_config('block_smartedu', 'aiprovider');
    $ai_model = get_config('block_smartedu', 'aimodel');
    $api_url = get_config('block_smartedu', 'apiurl');
    $enablecache = get_config('block_smartedu', 'enablecache');

    $cg = new content_generator($ai_provider, $ai_model, $api_url, $api_key, $enablecache);

    $contentlanguageaddon = '';
    if ($replycontentlanguage) {
        $detectedlanguage = $cg->block_smartedu_detect_language($content);
        if ($detectedlanguage !== '') {
            $contentlanguageaddon = get_string('prompt:replycontentlanguage', 'block_smartedu', $detectedlanguage) . "\n\n";
        }
    }

    // Generate summary when enabled by summary type.
    if ($summary_type !== 'none') {
        if ($summary_type == 'detailed') {
            $prompt = get_string('prompt:detailedsummary', 'block_smartedu', $content);
        } else {
            $prompt = get_string('prompt:simplesummary', 'block_smartedu', $content);
        }
        $prompt = $contentlanguageaddon . $prompt;

        $response = $cg->block_smartedu_generate($prompt);
        $summary = trim((string)($response ?? ''));
        if ($summary !== '') {
            $data_template['summary'] = $summary;
            $data_template['has_summary'] = true;
        }
    }

    // Generate study script.
    if ($generatestudyguide) {
        $prompt = get_string('prompt:studyscript', 'block_smartedu', $content);
        $prompt = $contentlanguageaddon . $prompt;
        $response = $cg->block_smartedu_generate($prompt);
        $response = preg_replace('/```html\s*(.*?)\s*```/s', '$1', (string)($response ?? ''));
        $response = trim($response);
        if ($response !== '') {
            $data_template['study_script_title'] = get_string('studyscript:title', 'block_smartedu');
            $data_template['study_script'] = $response;
            $data_template['has_studyguide'] = true;
        }
    }    

    if ($generatemindmap) {
        $prompt = get_string('prompt:mindmap', 'block_smartedu', $content);
        $prompt = $contentlanguageaddon . $prompt;
        $response = $cg->block_smartedu_generate($prompt, true);

        $mindmapdata = trim((string)($response ?? ''));
        if ($mindmapdata !== '') {
            $data_template['mind_map_title'] = get_string('mindmap:title', 'block_smartedu');
            $data_template['has_mindmap'] = true;
            $PAGE->requires->js_call_amd('block_smartedu/mindmap', 'init', [
                'mindMapData' => $mindmapdata,
            ]);
        }
    }
    
    if ($questions_number > 0) {
        $params = [
            'numquestions' => $questions_number,
            'classcontent' => $content
        ];

        $prompt = get_string('prompt:quizz', 'block_smartedu', $params);
        $prompt = $contentlanguageaddon . $prompt;
        $response = $cg->block_smartedu_generate($prompt, true);

        $data = json_decode((string)($response ?? ''));

        if (json_last_error() === JSON_ERROR_NONE && !empty($data->questions) && is_array($data->questions)) {
            foreach ($data->questions as $index => $question) {
                if (empty($question->question) || empty($question->options) || empty($question->feedbacks) || empty($question->correct_option)) {
                    continue;
                }

                $data_template['questions'][] = [
                    'question_number' => $index + 1,
                    'question_text' => $question->question,
                    'option_a' => $question->options->A ?? '',
                    'option_b' => $question->options->B ?? '',
                    'option_c' => $question->options->C ?? '',
                    'option_d' => $question->options->D ?? '',
                    'feedback_a' => $question->feedbacks->A ?? '',
                    'feedback_b' => $question->feedbacks->B ?? '',
                    'feedback_c' => $question->feedbacks->C ?? '',
                    'feedback_d' => $question->feedbacks->D ?? '',
                    'correct_option' => $question->correct_option,
                ];
            }

            if (!empty($data_template['questions'])) {
                $data_template['has_questions'] = true;
            }
        }
    }

    $hasanycontent = $data_template['has_summary']
        || $data_template['has_studyguide']
        || $data_template['has_mindmap']
        || $data_template['has_questions'];

    if (!$hasanycontent) {
        $data_template['no_content_generated'] = true;
        $data_template['no_content_message'] = get_string('nocontentgenerated', 'block_smartedu');
    }


    // Content generation finished.
    $data_template['has_error'] = false;
    $data_template['resource_name'] = $class_title;


    $data_template['send_responses_label'] = get_string('quizz:sendresponses', 'block_smartedu');
    $data_template['correct_answer_label'] = get_string('quizz:correct', 'block_smartedu');
    $data_template['wrong_answer_label'] = get_string('quizz:wrong', 'block_smartedu');
    $data_template['response_label'] = get_string('quizz:showresponse', 'block_smartedu');

} catch (Exception $e) {
    $has_error = true;
    $error_message = $e->getMessage();
    $data_template['has_error'] = true;
    $data_template['error_message'] = $error_message;
}

// Output the page.
echo $OUTPUT->header();
echo $OUTPUT->render_from_template('block_smartedu/results', $data_template);
echo $OUTPUT->footer();