import { ContentElementEditLink } from './ContentElementEditLink';
import { Html } from './Html';
import { Typo3Backend } from '../backend/Typo3Backend';
import type { DecorativeImage } from '../types';

/**
 * The images marked as decorative, as information: no finding, so the group never changes the result state.
 * A reviewer sees at a glance whether one of them carries information.
 */
export class DecorativeImagesRenderer {
  render(images: DecorativeImage[]): string {
    if (images.length === 0) {
      return '';
    }

    const items = images.map((image) => this.renderItem(image)).join('');

    return `<hr class="my-4">
    <section class="mb-4" aria-labelledby="a11y-decorative-heading" data-a11y-decorative-images>
        <h2 id="a11y-decorative-heading" class="h4 mb-3">
            ${Html.escape(Typo3Backend.getLabel('module.results.decorative'))}
            <span class="badge text-bg-secondary ms-1" id="a11y-decorative-count">${images.length}<span class="visually-hidden"> ${Html.escape(Typo3Backend.getLabel('module.results.decorative.countSuffix'))}</span></span>
        </h2>
        <div class="callout callout-info mb-3"><div class="callout-body"><p>${Html.escape(Typo3Backend.getLabel('module.results.decorative.info'))}</p></div></div>
        <ul class="list-unstyled d-flex flex-column gap-3">${items}</ul>
    </section>`;
  }

  // The thumbnail's alt text names the file: in this list the image is the subject, so it must not be empty.
  private renderItem(image: DecorativeImage): string {
    const thumbnail = /^https?:/i.test(image.src)
      ? `<img src="${Html.escape(image.src)}" alt="${Html.escape(image.fileName)}" width="64" height="64"
                 class="img-thumbnail object-fit-contain flex-shrink-0">`
      : '';

    return `<li class="d-flex align-items-center gap-3">
            ${thumbnail}
            <span class="flex-grow-1">${Html.escape(image.fileName)}</span>
            ${ContentElementEditLink.build(image.contentElementUid)}
        </li>`;
  }
}
