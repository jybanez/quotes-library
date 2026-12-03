# Public homepage hero

Task #583 applies the owner-approved design in Syndicatum #15329. The public homepage starts with the category label, quote and attribution, followed by the source citation and the three existing controls. The hero keeps the category artwork and readability overlay. The accessible page heading is “Quotes Library.”

The hero height now follows the featured quote. A repeatable before-and-after comparison used the same 37- and 232-character catalog texts at each width.

| Browser width | Quote starts higher | “Explore by topic” starts earlier for the short quote | “Explore by topic” starts earlier for the long quote |
| --- | ---: | ---: | ---: |
| 1440px | 248px | 315px | 268px |
| 390px | 171px | 242px | 270px |

Live signed-out checks found a 49-character and a 194-character quote at desktop width, and a 55-character and a 197-character quote at mobile width. The quote, attribution and controls fit without overlap or horizontal overflow. “Show another” updated the quote and changed the artwork when the category changed. “Read quote” opened the matching detail page. The browser test intercepted the Web Share call and verified that its payload contained the matching public quote URL. [Public homepage](https://quotes.wizaya.com/)
