.. _users-manual-text-contrast:

==========================
Contrast of text in images
==========================

Text that is part of an image, such as a headline on a banner, is not found by
the page scan. The extension can check its contrast on request. The feature has
to be switched on by an administrator, see
:ref:`configuration-text-contrast`, and you need access to the Accessibility
module.

Check an image
==============

*   In the **File list**, open the context menu of an image or the **...** menu
    of its row and choose **Check text contrast**.
*   In the metadata form of an image, press **Check contrast** in the contrast
    section.

The result shows the image with a numbered frame around every line of text, and
a list with the measured contrast of each line. The result opens in a dialog in
the file list. A click on **Check again** measures the image anew.

Every check is a request to the vision provider of the installation and costs
money, so it only runs when you press the button. The stored result is shown
until the file changes.

Reading the result
==================

Each line is rated with a badge that names the level in text, not only in
colour:

*   **Moderate** (below 3:1): the text is hard to read for many people even
    when it is large.
*   **Minor** (3:1 to below 4.5:1): sufficient only if the text is displayed
    large, which the check cannot know. The same badge marks lines that cannot
    be measured.
*   **OK** (4.5:1 and more).
*   Logos are exempt. Lines on a transparent background or without a
    recognisable colour cannot be measured and are marked with the reason.

SVG files are not checked.
