.. include:: /Includes.rst.txt

.. _feature-0000-1765670400:

======================================
Feature: #0000 - File name convention
======================================

See :issue:`0000`

Description
===========

The extension reports image files whose name says nothing about the image,
such as :file:`IMG_4711.jpg`, :file:`2024-05-12.jpg` or :file:`bild-1.jpg`.
The report is part of the image checks (rule :php:`file-name-convention`) and
a message after an upload or a rename in the backend. Both are behind the new
extension configuration switch :php:`features.fileNameCheck`, which is off by
default.

The convention knows five patterns: :php:`camera`, :php:`numeric`,
:php:`date`, :php:`hash` and :php:`generic`. The new :php:`date` pattern
recognises names that are only a date, which were formerly reported as
:php:`hash` with an unfitting message. Generic words are now also recognised
with a running number (:file:`bild-1`, :file:`image_02`); the number is
reported as :php:`counter` in the details of the finding.

Integrators can add or replace generic words and expressions and switch
patterns off with the PSR-14 event
:php:`\FGTCLB\A11yByDefault\Event\BeforeFileNameConventionConfigurationEvent`.

Impact
======

Nothing changes while :php:`features.fileNameCheck` is off. The alternative
text check :php:`suspicious-alt-text` keeps recognising alternative texts
that look like a camera file name, whatever the switch says.

.. index:: Backend, FAL, PHP-API, ext:a11y_by_default
