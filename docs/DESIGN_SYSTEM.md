# Design system

The [public site](https://www.beautyvan.se/) is a brand reference. Its public templates declare IBM Plex Serif and Onest. The foundation uses local system fonts while brand assets and font distribution are reviewed. The provisional tones are warm ivory `#F8F5EF`, deep charcoal `#202522`, muted champagne `#B69A72` and sage `#788C80`. Use charcoal for ordinary text on light surfaces and verify all role-specific foreground/background pairs before release.

Use accessible labels, visible focus, high-contrast status text and buttons sized for touch. Respect reduced motion and support Swedish first with English localization. The two web apps have independent boundaries. Theme sharing is limited to safe tokens and presentational components.

| Surface | Priorities |
|---|---|
| Admin | Responsive navigation, readable tables, drill-down charts and filters. Support light, dark and system preference. |
| Customer | Clear address and service steps, plain error messages, booking management and accessible tracking. |
| Staff | Clear next action, large controls and adaptive phone and tablet layouts. |

Use local assets during mock development. Test contrast, major screen widths, long strings, forms and accessible chart alternatives at each stage.
