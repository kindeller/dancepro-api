# Brand Style

## Approved design direction

- **Public website** — expressive, photographic and theatrical.
- **Customer galleries** — immersive, intuitive and media-focused.
- **Administration and hubs** — practical, compact and efficient.

## Where the guide applies

Use `resources/views/layouts/partials/brand-styles.blade.php` for the shared
web palette and font. Use Avenir Next Regular (400) for reading and Demi Bold
(600) for headings, navigation, tabs, buttons and badges. Keep 600 as the
maximum weight, including active and hover states. Fall back to Avenir, then
the device’s sans serif.
Keep the existing type sizes and spacing in account screens, tables and hubs.

Keep the shared navigation intact, including Home, the icons, active underline,
unread counts and hub links. Public website layout and copy changes belong
below the header. Keep custom studio and concert colours, printed documents
and email styles independent of the web palette.

## Approved colour palette

Use this palette across the public website, My Media, galleries, accounts,
hubs and admin. It contains 22 colours plus black and white. Existing
screens may still use earlier shades.

### Brand and navigation

| Colour | Hex | Use |
| --- | --- | --- |
| DancePro blue | `#00A1DD` | Logo, primary actions, focus indicators, Help outlines, tab lines and booking markers |
| Light blue | `#71D8FF` | Primary button hover, labels on navy and the active navigation underline |
| Link blue | `#075F84` | Links and labels on light backgrounds, active tab text, Help step numbers, competition icon, unread status and Studio Hub badge text |
| Navy | `#031C40` | Dark panels, photo captions, search buttons, app switcher and lettering on blue buttons |
| Navigation blue | `#213845` | Shared background for hovered and active menu items |
| Charcoal | `#101820` | Header, footer and headings on light backgrounds |

### Text and surfaces

| Colour | Hex | Use |
| --- | --- | --- |
| Slate | `#42545F` | Body text on light backgrounds |
| Outline blue | `#8CB6CB` | Secondary button borders on dark backgrounds |
| Pale grey | `#CFDAE0` | Gallery links and supporting text on dark backgrounds, dividers on light backgrounds |
| Off-white | `#F4F6F7` | Page background across the website and accounts |
| White | `#FFFFFF` | Light surfaces and text on dark backgrounds |
| Black | `#000000` | Photography backdrops, video players and overlays |

### Media and progress

| Colour | Hex | Use |
| --- | --- | --- |
| Ice blue | `#DFF4FC` | Help step circles and competition icon background |
| Lavender | `#EDF0FC` | Concert photo icon background |
| Mint | `#EBF7EF` | Concert video icon background |
| Indigo | `#465BB5` | Concert photo icon and concert favourites |
| Dark green | `#18794E` | Concert video icon, downloaded button, completed profiles and success text |
| Bright green | `#20A66A` | Progress bars, green shield and completion marker |

### Notices, tracking and awards

| Colour | Hex | Use |
| --- | --- | --- |
| Pale yellow | `#FFF2C9` | Coming soon background |
| Amber | `#865B00` | Warning text |
| Red | `#B42318` | Missing details, overdue text, inbox badge and red bolt |
| Gold | `#E8AD24` | Gold star and preparation marker |
| Purple | `#804BC7` | Purple heart and editing marker |
| Teal | `#159C9C` | Teal compass |

## Colour in use

### Navigation and buttons

The default menu background is charcoal. Hover and active items share
navigation blue. Only the current page gets the light blue underline.
Keep keyboard focus visible independently of the current page.

Use navy text on DancePro blue for primary website buttons. On hover,
change the background to light blue and keep the lettering navy.

### My Media icon pairs

Keep each icon on its own tinted background so people can distinguish the
three options. Display the media type beside the icon.

| Media type | Icon | Background |
| --- | --- | --- |
| Competition media | Link blue | Ice blue |
| Concert photos | Indigo | Lavender |
| Concert videos | Dark green | Mint |

## Shared interface guidance

Prefer:

- restrained layouts with clear hierarchy;
- mostly square controls and cards, currently `4px` radius;
- high contrast dark navigation with blue active states;
- simple uppercase navigation labels where appropriate;
- blue primary buttons with darker blue hover states in other suite interfaces.

Avoid:

- unrelated accent colours for primary actions;
- highly rounded pill-heavy styling;
- decorative gradients that compete with photography or video content.

## App icons

![DancePro app icons and alternate artwork](assets/dancepro-app-icons.png)

Use the supplied artwork at its original proportions. The Crew Hub outline
is for light backgrounds. The Mac uploader uses the upload arrow in the
Dock and beside the Uploader title. Show the arrow and aperture without
the square tile on the charcoal header. Keep the inverse DancePro
wordmark to the left of the divider.

For the uploader, use Avenir Next Regular and Demi Bold, the shared
media icon colours and a black photo preview. Keep native file pickers,
keyboard shortcuts and system controls. The SwiftUI palette and text
styles live in `Sources/DanceProUploader/UploaderStyle.swift` in the
[Mac Uploader repository](../README.md#native-app-repositories).

## Related Documentation

- [DancePro website writing guide](Website-Writing-Style.md)
- [Git Workflow](Git-Workflow.md)
- [Architecture](Architecture.md)
