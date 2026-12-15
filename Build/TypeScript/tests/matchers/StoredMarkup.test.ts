import { isStoredMarkup } from '../../src/matchers/StoredMarkup';

function rendered(html: string): Element {
  const page = document.implementation.createHTMLDocument('Scanned page');
  page.body.innerHTML = html;
  const element = page.body.firstElementChild;
  if (element === null) {
    throw new Error('No element rendered');
  }
  return element;
}

describe('isStoredMarkup', () => {
  it('finds an element of the stored text', () => {
    expect(
      isStoredMarkup(rendered('<p lang="xx-invalid">Text</p>'), ['<p>Intro</p><p lang="xx-invalid">Text</p>']),
    ).toBe(true);
  });

  it('finds an element without text, such as an empty heading', () => {
    expect(isStoredMarkup(rendered('<h2>&nbsp;</h2>'), ['<h2>&nbsp;</h2><p>Text</p>'])).toBe(true);
  });

  it('ignores what the rendering changes: link targets, image sources, classes and ids', () => {
    expect(
      isStoredMarkup(rendered('<a href="/en/about" class="link" id="x">About us</a>'), [
        '<a href="t3://page?uid=2">About us</a>',
      ]),
    ).toBe(true);
    expect(isStoredMarkup(rendered('<img src="/fileadmin/_processed_/a.jpg">'), ['<img src="fileadmin/a.jpg">'])).toBe(
      true,
    );
    expect(
      isStoredMarkup(rendered('<table class="contenttable"><tbody><tr><th></th></tr></tbody></table>'), [
        '<table><tr><th></th></tr></table>',
      ]),
    ).toBe(true);
  });

  it('does not find an element the stored text does not have', () => {
    expect(isStoredMarkup(rendered('<img src="/_assets/icon.svg">'), ['<p>Text</p>'])).toBe(false);
    expect(isStoredMarkup(rendered('<h2 class="ce-headline"></h2>'), ['<p>Text</p>'])).toBe(false);
  });

  it('does not find an element whose text differs', () => {
    expect(
      isStoredMarkup(rendered('<a href="/news/1">Read more</a>'), ['<a href="t3://page?uid=2">About us</a>']),
    ).toBe(false);
  });

  it('does not find an element whose role or language differs', () => {
    expect(isStoredMarkup(rendered('<div role="button"></div>'), ['<div></div>'])).toBe(false);
    expect(isStoredMarkup(rendered('<p lang="de">Text</p>'), ['<p lang="en">Text</p>'])).toBe(false);
  });

  it('does not take the plain text of a field for an element', () => {
    expect(isStoredMarkup(rendered('<h2>A header</h2>'), ['A header'])).toBe(false);
  });

  it('finds nothing without stored text', () => {
    expect(isStoredMarkup(rendered('<p>Text</p>'), [])).toBe(false);
  });
});
