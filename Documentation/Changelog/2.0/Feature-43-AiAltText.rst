.. _feature-43:

===========================================================
Feature: #43 - AI generated alternative text suggestions
===========================================================

Description
===========

The extension can suggest alternative texts for images with a vision model.
The feature is optional and off by default. It is switched on with
:confval:`features.aiAltText <confval-features-aitalttext>` in the extension
configuration.

While the switch is on, the alternative text field of an image reference
(:sql:`sys_file_reference`) and of the file metadata
(:sql:`sys_file_metadata`) gets a button **Suggest alt text with AI**. The
button inserts a suggestion into the field. Nothing is saved until the editor
saves the record. The state is announced to screen readers through a live
region.

The button is shown to backend users who may open the Accessibility module,
and the route refuses everyone else with HTTP 403. A user additionally needs
edit access to the record and its page. For file metadata, and for a new image
reference before its first save, the user also needs read access to the file
within the own file mounts. The button only appears where the route accepts
the request.

Three providers are included: Ollama (a server of your own), OpenAI and
Anthropic. The Anthropic provider uses ``claude-sonnet-5-5`` by default. The
request asks for low effort and allows 4000 output tokens, and it reports a
refused or cut-off answer with a message of its own. A further provider only
needs a class that implements
:php:`FGTCLB\A11yByDefault\Vision\VisionProviderInterface`; the factory finds
it through its tag.

The image is scaled before it is sent: first by the image processing of TYPO3
(ImageMagick or GraphicsMagick), and with the PHP extension GD when that
fails. The AI alt text works without GD. Without GD and without a graphics
processor the image cannot be prepared, which is reported as an error for that
image.

The AJAX route :php:`a11y_by_default_generate_alt_text` accepts POST requests
only, because every call is billed by the provider. It answers with HTTP 404
while the switch is off.

The command :bash:`a11y-by-default:generate-alt-text` writes alternative texts
for all images without one. It asks for confirmation above 50 images and
fails without a terminal unless :bash:`--limit` or :bash:`--yes` is given.
Texts that exceed the length of the field are skipped, never truncated. Every
failed image is reported and the run goes on.

Impact
======

Without the switch nothing changes: no wizard, no JavaScript, a route that
answers 404 and a command that stops with a message.

With the switch on, images are sent to the configured provider. Hosted
providers (OpenAI, Anthropic) receive the images and the prompt. Choose Ollama
when images must not leave your infrastructure. See :ref:`configuration-ai-alt-text`
for the setup and the data protection notes, and :ref:`users-manual-ai-alt-text`
for the editors.

Clear all caches after changing the switch, because the form configuration is
built from it.

.. index:: Backend, FormEngine, CLI, ext:a11y_by_default
