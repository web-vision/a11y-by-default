.. _configuration-ai-alt-text:

=============================
AI alt text: provider and CLI
=============================

The AI alt text suggests alternative texts for images, see
:ref:`users-manual-ai-alt-text`. The switch and all provider settings are in
the extension configuration, see :ref:`extension-configuration-vision`.

Set up a provider
=================

1.  Switch on :confval:`features.aiAltText <confval-features-aitalttext>`.
2.  Choose the :confval:`provider <confval-provider>` and fill in its settings.
3.  Clear all caches. The form configuration is built from the switch.

Ollama
    Set :confval:`ollamaEndpoint <confval-ollamaendpoint>` to your server and
    :confval:`ollamaModel <confval-ollamamodel>` to a model that accepts
    images. The images stay on your infrastructure.

OpenAI
    Set :confval:`openaiApiKey <confval-openaiapikey>`. The model is set in
    :confval:`openaiModel <confval-openaimodel>`.

Anthropic
    Set :confval:`anthropicApiKey <confval-anthropicapikey>`. The default
    model is ``claude-sonnet-5-5``. The alt text request asks for low effort
    and allows 4000 output tokens, sends no temperature and does not force a
    tool call. A model older than the 4.6 generation does not receive the
    effort setting.

The configured provider is never replaced by another one. When it is not
usable, for example because the key is missing, the request fails with an
error instead of sending the image to a different service.

Requests need no extra PHP package: the extension uses the HTTP client of
TYPO3.

Who may request a suggestion
============================

The button and the route behind it are limited to backend users who may open
the Accessibility module, see :ref:`feature-47`. Every request is billed by a
hosted provider, so give the module only to the groups that should cause these
costs. In addition:

*   For an image reference in a content element, the user needs edit access
    to the reference and its page, and read access to the file.
*   For a new image reference before its first save, the file additionally
    has to lie within the user's own file mounts.
*   For file metadata, the user needs edit access to the metadata and read
    access to the file.

The button only appears where these conditions are met.

Data protection
===============

.. important::

   OpenAI and Anthropic are hosted services. The image of every request and
   the prompt are sent to them, and the provider processes them under its own
   terms. Check that this is allowed for your images, inform your data
   protection officer and conclude a data processing agreement where it is
   required. Ollama on a server of your own does not send the image to a third
   party.

The API keys are stored in the system configuration. Anyone who can read it can
use the key.

Image preparation
=================

Images are scaled down before they are sent, because a smaller image is faster
and cheaper and tells the model no less. TYPO3 scales them with ImageMagick or
GraphicsMagick. When that is not available or fails, the PHP extension **GD**
takes over; the PHP extension **exif** lets it honour the orientation of a
photo.

The feature works without GD when a graphics processor is configured. When the
image can be prepared neither way, that image is reported as "could not be
prepared" and nothing is sent.

The prompt
==========

The default prompt asks for a short, functional alternative text and names the
language of the record. :confval:`customPrompt <confval-customprompt>` replaces
it; the language request is added to it as well. The length is limited by the
prompt only. The field of the file metadata has no length limit by default; a
limit that you set in the TCA is honoured by the command, see below.

The AJAX route
==============

The wizard calls the backend route ``a11y_by_default_generate_alt_text`` with
POST. It checks that the backend user may edit the record, its language and the
file, and answers with HTTP 404 while the feature is off.

.. _configuration-ai-alt-text-command:

The command
===========

The command writes alternative texts into the file metadata of all images that
have none, through the DataHandler, so the changes appear in the history. It
works on the live workspace only: versions of the file metadata in a workspace
are not touched, and files that are marked as missing are skipped.

.. code-block:: bash

   vendor/bin/typo3 a11y-by-default:generate-alt-text --limit=20 --dry-run

``--limit=<n>``
    Process at most this many images. 0 processes all.

``--dry-run``
    Ask the provider but do not write. The images are still sent, so the
    run costs as much as a real one.

``--yes``, ``-y``
    Process all images without asking. Without ``--limit`` the command asks
    for confirmation above 50 images. Without a terminal it refuses to run
    instead, unless ``--yes`` is given.

``--site=<identifier>``
    Site whose languages decide the prompt language. Without it the
    :confval:`default site <confval-defaultsite>` or the first site is used.

Every image is reported on its own. An image that fails, for example because
it could not be prepared or the provider answered with an error, is counted and
named, and the run continues. A text that is longer than the field allows is
skipped, never truncated. When a provider reports a rate limit, the command
waits and tries again up to three times. The exit code is not 0 when at least
one image failed.

While the feature is off the command stops with a message.
