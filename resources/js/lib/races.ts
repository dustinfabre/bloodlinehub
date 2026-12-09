import type {
    EntryStatus,
    Flight,
    FlightResult,
    RaceKind,
} from '@/types/races';

// The tag on race cards and race pages
export const KIND_TAGS: Record<RaceKind, { label: string; className: string }> =
    {
        one_loft: {
            label: 'One-loft',
            className:
                'bg-sky-100 text-sky-900 dark:bg-sky-500/15 dark:text-sky-200',
        },
        club: {
            label: 'Club season',
            className: 'bg-secondary text-secondary-foreground',
        },
        derby: {
            label: 'Derby',
            className: 'bg-primary text-primary-foreground',
        },
        training: {
            label: 'Training log',
            className: 'bg-muted text-muted-foreground',
        },
    };

export const kindTagClass =
    'inline-flex rounded-md px-2 py-1 text-[11px] font-bold tracking-wide uppercase';

// A bird's status in one race, as a chip
export const ENTRY_STATUS_STYLES: Record<EntryStatus, string> = {
    flying: 'bg-primary text-primary-foreground',
    missing:
        'bg-orange-100 text-orange-800 dark:bg-orange-500/15 dark:text-orange-200',
    lost: 'bg-slate-200 text-slate-700 dark:bg-slate-500/20 dark:text-slate-200',
    dead: 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300',
    withdrawn: 'bg-muted text-muted-foreground',
    finished: 'bg-gold text-navy',
};

// A flying bird the race offers to mark missing ("Missing?")
export const MISSING_OFFER_STYLE =
    'border border-dashed border-orange-400 bg-orange-50 text-orange-800 dark:border-orange-400/60 dark:bg-orange-500/10 dark:text-orange-200';

export const ENTRY_STATUS_LABELS: Record<EntryStatus, string> = {
    flying: 'Flying',
    missing: 'Missing',
    lost: 'Lost',
    dead: 'Dead',
    withdrawn: 'Withdrawn',
    finished: 'Finished',
};

// Small result chips in the race sheet and standings
export const OUTCOME_CHIPS = {
    clocked: 'border border-primary/80 text-foreground',
    late: 'bg-secondary text-secondary-foreground',
    not_home:
        'bg-orange-100 text-orange-800 dark:bg-orange-500/15 dark:text-orange-200',
    add: 'border border-dashed border-gold text-foreground',
};

// 1st, 2nd, 3rd, 11th, 22nd
export const ordinal = (n: number): string => {
    const rem = n % 100;
    const suffix =
        rem >= 11 && rem <= 13
            ? 'th'
            : (({ 1: 'st', 2: 'nd', 3: 'rd' } as Record<number, string>)[
                  n % 10
              ] ?? 'th');
    return `${n}${suffix}`;
};

const number = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });

// "1,284" (m/min)
export const formatSpeed = (
    speed: number | string | null | undefined,
): string =>
    speed === null || speed === undefined || speed === ''
        ? ''
        : number.format(Number(speed));

// "12/1,840", or "12th" without the field size
export const formatPlace = (
    position: number,
    of: number | null | undefined,
): string => (of ? `${position}/${number.format(of)}` : ordinal(position));

export const formatCount = (n: number): string => number.format(n);

// A date-only value ("2026-12-06") as a local date, so it never shifts a day with the time zone
export const parseDay = (value: string): Date => {
    const [year, month, day] = value.slice(0, 10).split('-').map(Number);
    return new Date(year, month - 1, day);
};

// "Dec 6", or "Dec 6, 2025" in another year
export const formatDay = (value: string | null | undefined): string => {
    if (!value) return '';
    const date = parseDay(value);
    return date.toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year:
            date.getFullYear() === new Date().getFullYear()
                ? undefined
                : 'numeric',
    });
};

// "Sat, Dec 6"
export const formatWeekday = (value: string | null | undefined): string =>
    value
        ? parseDay(value).toLocaleDateString('en-US', {
              weekday: 'short',
              month: 'short',
              day: 'numeric',
          })
        : '';

// Today as "2026-12-08", in the local time zone
export const today = (): string => {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
};

// "120 km"
export const formatDistance = (
    flight: Pick<Flight, 'distance' | 'distance_unit'>,
): string =>
    flight.distance && Number(flight.distance) > 0
        ? `${number.format(Number(flight.distance))} ${flight.distance_unit}`
        : '';

const seconds = (time: string): number | null => {
    const match = /^(\d{1,2}):(\d{2})(?::(\d{2}))?$/.exec(time.trim());
    if (!match) return null;
    return (
        Number(match[1]) * 3600 + Number(match[2]) * 60 + Number(match[3] ?? 0)
    );
};

// Speed in m/min from the release, as the server works it out (RaceFlightController::speed)
export const speedFrom = (
    arrival: string | null | undefined,
    release: string | null | undefined,
    distance: string | number | null | undefined,
    unit: string,
): number | null => {
    if (!arrival || !release || !distance || Number(distance) <= 0) return null;
    const arrived = seconds(arrival);
    const released = seconds(release);
    if (arrived === null || released === null || arrived <= released)
        return null;
    const metres = Number(distance) * (unit === 'mi' ? 1609.344 : 1000);
    return metres / ((arrived - released) / 60);
};

// "06:30" or "06:30:15"
export const isTime = (value: string): boolean => seconds(value) !== null;

// What a result cell says: the main line and the small line under it
export const resultCell = (
    result: FlightResult | undefined,
    fieldSize: number | null,
): {
    main: string;
    sub: string;
    chip: keyof typeof OUTCOME_CHIPS | null;
} | null => {
    if (!result) return null;
    if (result.outcome === null)
        return { main: 'Basketed', sub: '', chip: null };
    if (result.outcome === 'not_home')
        return { main: 'Not home', sub: '', chip: 'not_home' };
    if (result.outcome === 'late')
        return {
            main: 'Late',
            sub: result.arrived_on ? formatDay(result.arrived_on) : '',
            chip: 'late',
        };
    if (result.position)
        return {
            main: formatPlace(result.position, fieldSize),
            sub: formatSpeed(result.speed),
            chip: null,
        };
    if (result.speed !== null)
        return {
            main: formatSpeed(result.speed),
            sub: result.home_order ? ordinal(result.home_order) : '',
            chip: null,
        };
    if (result.home_order)
        return { main: ordinal(result.home_order), sub: 'home', chip: null };
    return { main: 'Clocked', sub: '', chip: 'clocked' };
};

const hostOf = (url: string): string | null => {
    try {
        return new URL(url).hostname.replace(/^www\./, '');
    } catch {
        return null;
    }
};

export const isFacebook = (url: string): boolean =>
    /(^|\.)(facebook\.com|fb\.com|fb\.me)$/i.test(hostOf(url) ?? '');

// What a race link says: its label, else "Facebook" or the site's name ("oneloftrace.live")
export const linkLabel = (link: {
    label: string | null;
    url: string;
}): string =>
    link.label?.trim() ||
    (isFacebook(link.url) ? 'Facebook' : (hostOf(link.url) ?? link.url));
