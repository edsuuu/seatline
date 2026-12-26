export class Matrix {
    static readonly heights = { 320: 640, 375: 812, 768: 1024, 1024: 768, 1440: 900, 1920: 1080 } as const;
    static readonly widths = [320, 375, 768, 1024, 1440, 1920] as const;
    static readonly flowWidths = [375, 1440] as const;
    static readonly themes = ['dark', 'light'] as const;
    static readonly motions = ['no-preference', 'reduce'] as const;
}
