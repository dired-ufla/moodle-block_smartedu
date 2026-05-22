v.2.3.0
-------------
- Add a new setting to force AI responses in the language of the analyzed lesson content
- Detect predominant lesson language automatically before generating AI output
- Apply language alignment to summaries, study guides, mind maps, quizzes, and forum summaries
- Document the new language-response setting in README (EN/PT-BR)

v.2.2.0
-------------
- Add support for multiple AI models in the same setting using comma-separated values
- Implement sequential model fallback per provider (tries first model, then next, until success)
- Keep generic provider error message when all configured models fail
- Update model field guidance with README link and usage recommendations
- Document model fallback flow and examples in README (EN/PT-BR)

v.2.1.0
-------------
- Add a new "None" option in summary type selection to disable AI summary generation
- Keep "Simple" as the default summary type for backward compatibility
- Show a warning message when no content is generated and instruct users to review block settings
- Apply summary disable behavior to both resource/url and forum flows

v.2.0.0
-------------
- Now the plugin works with local AI providers 

v.1.11.1
-------------
- Fix set context bug 

v.1.11.0
-------------
- Provide support for Spanish language 

v.1.10.2
-------------
- Change Gemini model from 2.0-flash to 1.5-flash, because of 2.0-flash instability. In future releases, we intent to provide automatic model selection.

v.1.10.1
-------------
- Prevent save cache when AI fails

v.1.10.0
-------------
- Fix plugin URL
- Add new types of user configurations

v.1.9.0
-------------
- Automatically create the 'smartedu-hide' tag that can be used by users

v.1.8.0
-------------
- Allow users to hide items from the plugin using the tag 'smartedu-hide'

v.1.7.1
-------------
- Set request timeout higher 
- Shows Google Slides title

v.1.7.0
-------------
- Works with Google Slides 

v.1.6.3
-------------
- Fix extra commas in mindmap JSON 

v.1.6.2
-------------
- Fix chatGPT prompts

v.1.6.1
-------------
- Improve plugin error messages

v.1.6.0
-------------
- Works with mindmaps

v.1.5.0
-------------
- Shows questions feedbacks

v.1.4.1
-------------
- Fix "send responses" button visibility

v.1.4.0
-------------
- Include news types of forum, such as single, qanda and eachuser

v.1.3.0
-------------
- Summarizes the discussions of a forum

v.1.2.1
-------------
- Implement interactive quiz mode

v.1.1.1
--------------
- Fix bootstrap class to be compatible with Moodle 5
