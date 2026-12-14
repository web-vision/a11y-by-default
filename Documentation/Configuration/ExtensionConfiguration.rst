.. _extension-configuration-settings:

=======================
Extension configuration
=======================

All settings are in **Admin Tools > Settings > Extension Configuration > a11y_by_default**.
They are system-wide backend settings. Clear all caches after changing a
feature switch, because the form configuration is built from it.

.. _extension-configuration-features:

Feature switches
================

Every switch is off by default. While a switch is off, nothing of its feature
is visible in the backend.

..  confval:: features.aiAltText
    :name: confval-features-aitalttext
    :type: boolean
    :Default: 0

    Suggests alt texts for images with a vision model. Configure the provider
    in the sections below.

..  confval:: features.textContrast
    :name: confval-features-textcontrast
    :type: boolean
    :Default: 0

    Measures the contrast of text in images on demand. The measurement reads
    the pixels of the image with the PHP extension **GD**. Without GD the
    switch has no effect, even when it is on.

..  confval:: features.fileNameCheck
    :name: confval-features-filenamecheck
    :type: boolean
    :Default: 0

    Reports file names that do not describe an image, for example names given
    by a camera, in the image checks and with a message after an upload or a
    rename in the backend. The convention can be adjusted with an event, see
    :ref:`file-name-convention`. The check of alternative texts that look like
    a camera file name does not depend on this switch.

.. _extension-configuration-vision:

Vision provider
===============

These settings only matter when ``features.aiAltText`` is on. The setup, the
data protection notes and the command are described in
:ref:`configuration-ai-alt-text`.

..  confval:: provider
    :name: confval-provider
    :type: options (ollama, openai, anthropic)
    :Default: ollama

    The vision model that writes the suggestions.

..  confval:: timeout
    :name: confval-timeout
    :type: integer
    :Default: 300

    HTTP request timeout in seconds.

..  confval:: customPrompt
    :name: confval-customprompt
    :type: text
    :Default: (empty)

    Replaces the default prompt. Leave empty to use the default.

..  confval:: defaultSite
    :name: confval-defaultsite
    :type: string
    :Default: (empty)

    Site identifier for multi-site installations. It decides the prompt
    language of file metadata, which has no page context. Empty uses the first
    configured site.

..  confval:: ollamaEndpoint
    :name: confval-ollamaendpoint
    :type: string
    :Default: (empty)

    URL of the Ollama server, for example ``http://localhost:11434``.

..  confval:: ollamaModel
    :name: confval-ollamamodel
    :type: string
    :Default: qwen2.5vl:7b

    Name of the Ollama model.

..  confval:: openaiApiKey
    :name: confval-openaiapikey
    :type: string
    :Default: (empty)

    API key for OpenAI.

..  confval:: openaiModel
    :name: confval-openaimodel
    :type: string
    :Default: gpt-4o

    Name of the OpenAI model.

..  confval:: anthropicApiKey
    :name: confval-anthropicapikey
    :type: string
    :Default: (empty)

    API key for Anthropic.

..  confval:: anthropicModel
    :name: confval-anthropicmodel
    :type: string
    :Default: claude-sonnet-5-5

    Name of the Anthropic model.

.. _extension-configuration-checks:

Checks
======

..  confval:: suspiciousAltTextMinLength
    :name: confval-suspiciousalttextminlength
    :type: integer
    :Default: 5

    Alt texts with fewer characters are reported as suspicious. This applies
    to the image data checks.

..  confval:: disableBuiltInImageRules
    :name: confval-disablebuiltinimagerules
    :type: boolean
    :Default: 1

    Hides the image rules of the page scan, because the image data checks
    cover them. It takes effect together with the image data checks.
