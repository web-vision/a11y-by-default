.. _configuration-text-contrast:

==============================
Text contrast: requirements
==============================

The contrast check for text in images is described for editors in
:ref:`users-manual-text-contrast`. It is switched on with
:confval:`features.textContrast <confval-features-textcontrast>`.

Requirements
============

*   The PHP extension **GD**. It reads the pixels. Without GD the switch has no
    effect: the buttons do not appear and the routes answer with HTTP 404.
    Administrators see a hint in the metadata form of an image, and
    EXT:reports, if installed, shows a status entry.
*   A vision provider that answers with structured data. It is configured as
    for the AI alt text, see :ref:`configuration-ai-alt-text`. The Anthropic
    model ``claude-sonnet-5-5`` is the default; ``claude-sonnet-4-5`` cannot
    answer in the required form.
*   :php:`memory_limit` of at least 256M and :php:`max_execution_time` of about
    240 seconds for the backend requests that measure, because originals up to
    4096 px are measured at full size.
*   Clear all caches after changing the switch.

Access
======

The check is only offered to backend users who may open the accessibility
module, see :ref:`installation-next-steps`. A check can only be started with
read access to the file, a writable file mount and the right to edit
:sql:`sys_file_metadata`.

Data
====

The result of a check is stored per file in the table
:sql:`tx_a11ybydefault_text_contrast`. It is valid for the hash and the
modification time of the file and is removed with the file. The image is sent
to the configured provider; see the data protection notes in
:ref:`configuration-ai-alt-text`.
