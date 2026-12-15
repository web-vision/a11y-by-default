.. _feature-69:

=====================================================================
Feature: #69 - Findings in the element "Plain HTML" go to the editor
=====================================================================

Description
===========

The markup of the element **Plain HTML** passes no processing of the rich
text editor, so any rule can report it, also one that is a developer task in
every other content element. Whoever may create the element answers for its
markup.

A finding assigned to such an element now goes to the editor whatever its
rule, with a hint that the markup comes from that element. Rules that judge
the page as a whole keep their own responsibility.

Impact
======

The content facts of a content element carry the new flag ``rawMarkup``,
which is set for the element **Plain HTML**.

.. index:: Backend, JavaScript, ext:a11y_by_default
