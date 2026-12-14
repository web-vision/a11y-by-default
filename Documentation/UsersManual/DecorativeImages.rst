.. _users-manual-decorative-images:

=================
Decorative images
=================

Mark an image as decorative when it only decorates and carries no
information. Screen readers then skip it, and it needs no alternative text.

1.  Edit the content element with the image and open the image reference.
2.  Switch on **Decorative image**.

While the toggle is on, the **Alternative text** field is hidden. The form
reloads when you switch the toggle.

Good to know:

*   The toggle is off for every image. No image is marked automatically.
*   The toggle has no effect on an image that is a link or that opens enlarged
    on click. The link needs a name, so the website outputs the alternative
    text of the image. Describe the image or the target of the link there.
*   Only mark an image that is truly decorative. An image that carries
    information needs an alternative text.

.. _users-manual-decorative-images-scan:

What the scan reports
=====================

The accessibility scan respects the toggle. It skips the checks for
alternative texts on a decorative image and reports two cases:

*   **An image without an alternative text is not marked as decorative.** The
    page shows the image with an empty alternative text, which screen readers
    take as "decorative". Open the image reference and either describe the
    image or switch on **Decorative image**. This finding goes to you as long
    as no alternative text is stored for the image.
*   **An image marked as decorative is still announced.** The template of the
    website ignores the toggle. This is a task for your developers, see
    :ref:`configuration-decorative-site-sets`.

Images marked as decorative are not reported as findings. The module lists
them in their own group **Marked as decorative**, with a small preview, so
you can see at a glance whether an image with content is among them. The list
does not change the result of the scan: a page without findings stays green.
Use **Edit** next to an image to open its content element.

Good to know:

*   The scan matches the images on the page with the references by file name.
    If the same file is used twice with different settings, the toggle only
    applies when both references agree. Otherwise the finding goes to your
    developers.
*   The scan only knows the images of content elements. Images from page
    properties, news or plug-ins have no toggle and are checked as before.
*   The language of a translated content element is not taken into account.
    The toggle of the reference in the default language counts for the scan.
*   The page module hint above the content counts the findings only. It does
    not list the decorative images.

