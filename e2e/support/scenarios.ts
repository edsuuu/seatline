export type Scenario = { port: number; now: string; seeder: string; isRunning?: boolean };

const first = Number(process.env.E2E_PORT ?? 4372);
const saoPaulo = (time: string): string => `2026-11-13T${time}:00-03:00`;

// Uma casa por porta, cada uma com o seu banco. As cinco primeiras linhas os testes mudam; as outras só são lidas.
export class Scenarios {
    static readonly all = {
        demo: { port: first, now: saoPaulo('19:00'), seeder: 'DatabaseSeeder' },
        turn: { port: first + 3, now: saoPaulo('20:05'), seeder: 'Scenarios\\CrowdedNightSeeder' },
        editor: { port: first + 4, now: saoPaulo('19:00'), seeder: 'Scenarios\\FreshHouseSeeder' },
        porch: { port: first + 8, now: '2026-11-13T19:00:00-05:00', seeder: 'Scenarios\\QuietNightSeeder' },
        journey: { port: first + 9, now: saoPaulo('19:00'), seeder: 'Scenarios\\JourneySeeder' },
        crowded: { port: first + 5, now: saoPaulo('20:05'), seeder: 'Scenarios\\CrowdedNightSeeder' },
        fresh: { port: first + 6, now: saoPaulo('19:00'), seeder: 'Scenarios\\FreshHouseSeeder' },
        quiet: { port: first + 7, now: '2026-10-31T18:00:00-04:00', seeder: 'Scenarios\\QuietNightSeeder' },
        // Para prints e vídeo: o relógio parte de `now` e anda, com o agendador ligado.
        film: { port: first + 11, now: saoPaulo('19:05'), seeder: 'DatabaseSeeder', isRunning: true },
        line: { port: first + 10, now: saoPaulo('20:05'), seeder: 'Scenarios\\LineSeeder' },
    } satisfies Record<string, Scenario>;

    static readonly site = 'http://127.0.0.1:4374';

    static url(name: keyof typeof Scenarios.all): string {
        return `http://127.0.0.1:${Scenarios.all[name].port}`;
    }
}
