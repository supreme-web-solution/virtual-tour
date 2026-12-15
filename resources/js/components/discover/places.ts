/**
 * Places to search in, so nobody has to guess how to write a location. These
 * are suggestions only: any town can still be typed.
 */

export type Country = {
    name: string;
    /** What the second box is called: State, Province, Region… */
    regionLabel: string;
    /** Region name to its best known cities. */
    regions: Record<string, string>;
};

export const COUNTRIES: Country[] = [
    {
        name: 'United States',
        regionLabel: 'State',
        regions: {
            Alabama: 'Birmingham|Huntsville|Mobile|Montgomery|Tuscaloosa',
            Alaska: 'Anchorage|Fairbanks|Juneau',
            Arizona: 'Phoenix|Tucson|Scottsdale|Mesa|Tempe|Chandler|Flagstaff',
            Arkansas: 'Little Rock|Fayetteville|Bentonville|Fort Smith',
            California:
                'Los Angeles|San Diego|San Francisco|San Jose|Sacramento|Oakland|Long Beach|Irvine|Santa Monica|Palm Springs',
            Colorado:
                'Denver|Colorado Springs|Boulder|Aurora|Fort Collins|Aspen',
            Connecticut: 'Stamford|Hartford|New Haven|Greenwich|Bridgeport',
            Delaware: 'Wilmington|Dover|Newark',
            'District of Columbia': 'Washington',
            Florida:
                'Miami|Orlando|Tampa|Jacksonville|Fort Lauderdale|Naples|Sarasota|St. Petersburg|West Palm Beach',
            Georgia: 'Atlanta|Savannah|Augusta|Alpharetta|Athens',
            Hawaii: 'Honolulu|Kailua|Lahaina|Hilo',
            Idaho: "Boise|Meridian|Coeur d'Alene|Idaho Falls",
            Illinois: 'Chicago|Naperville|Evanston|Springfield|Peoria',
            Indiana: 'Indianapolis|Fort Wayne|Carmel|Bloomington',
            Iowa: 'Des Moines|Cedar Rapids|Iowa City|Davenport',
            Kansas: 'Wichita|Overland Park|Topeka|Lawrence',
            Kentucky: 'Louisville|Lexington|Bowling Green',
            Louisiana: 'New Orleans|Baton Rouge|Lafayette|Shreveport',
            Maine: 'Portland|Bangor|Bar Harbor',
            Maryland: 'Baltimore|Annapolis|Bethesda|Rockville|Frederick',
            Massachusetts: 'Boston|Cambridge|Worcester|Springfield|Salem',
            Michigan: 'Detroit|Grand Rapids|Ann Arbor|Lansing|Traverse City',
            Minnesota: 'Minneapolis|St. Paul|Rochester|Duluth',
            Mississippi: 'Jackson|Gulfport|Oxford|Biloxi',
            Missouri: 'Kansas City|St. Louis|Springfield|Columbia',
            Montana: 'Bozeman|Billings|Missoula|Helena',
            Nebraska: 'Omaha|Lincoln|Grand Island',
            Nevada: 'Las Vegas|Henderson|Reno',
            'New Hampshire': 'Manchester|Nashua|Portsmouth|Concord',
            'New Jersey': 'Jersey City|Newark|Hoboken|Princeton|Atlantic City',
            'New Mexico': 'Albuquerque|Santa Fe|Las Cruces',
            'New York':
                'New York|Brooklyn|Queens|Buffalo|Rochester|Albany|White Plains',
            'North Carolina':
                'Charlotte|Raleigh|Durham|Greensboro|Asheville|Wilmington',
            'North Dakota': 'Fargo|Bismarck|Grand Forks',
            Ohio: 'Columbus|Cleveland|Cincinnati|Toledo|Dayton',
            Oklahoma: 'Oklahoma City|Tulsa|Norman',
            Oregon: 'Portland|Eugene|Bend|Salem',
            Pennsylvania: 'Philadelphia|Pittsburgh|Allentown|Lancaster|Erie',
            'Rhode Island': 'Providence|Newport|Warwick',
            'South Carolina':
                'Charleston|Columbia|Greenville|Myrtle Beach|Hilton Head',
            'South Dakota': 'Sioux Falls|Rapid City',
            Tennessee: 'Nashville|Memphis|Knoxville|Chattanooga|Franklin',
            Texas: 'Austin|Houston|Dallas|San Antonio|Fort Worth|El Paso|Plano|Arlington|Frisco',
            Utah: 'Salt Lake City|Provo|Park City|St. George',
            Vermont: 'Burlington|Montpelier|Stowe',
            Virginia:
                'Virginia Beach|Richmond|Arlington|Alexandria|Norfolk|Charlottesville',
            Washington: 'Seattle|Spokane|Tacoma|Bellevue|Vancouver',
            'West Virginia': 'Charleston|Morgantown|Huntington',
            Wisconsin: 'Milwaukee|Madison|Green Bay',
            Wyoming: 'Jackson|Cheyenne|Casper',
        },
    },
    {
        name: 'Canada',
        regionLabel: 'Province',
        regions: {
            Alberta: 'Calgary|Edmonton|Banff',
            'British Columbia': 'Vancouver|Victoria|Kelowna|Surrey|Whistler',
            Manitoba: 'Winnipeg|Brandon',
            'New Brunswick': 'Moncton|Fredericton|Saint John',
            'Newfoundland and Labrador': "St. John's",
            'Nova Scotia': 'Halifax',
            Ontario:
                'Toronto|Ottawa|Mississauga|Hamilton|London|Kitchener|Niagara Falls',
            'Prince Edward Island': 'Charlottetown',
            Quebec: 'Montreal|Quebec City|Laval|Gatineau',
            Saskatchewan: 'Saskatoon|Regina',
        },
    },
    {
        name: 'United Kingdom',
        regionLabel: 'Nation',
        regions: {
            England:
                'London|Manchester|Birmingham|Leeds|Liverpool|Bristol|Brighton|Oxford|Cambridge|Bath',
            Scotland: 'Edinburgh|Glasgow|Aberdeen|Inverness',
            Wales: 'Cardiff|Swansea|Newport',
            'Northern Ireland': 'Belfast|Derry',
        },
    },
    {
        name: 'Australia',
        regionLabel: 'State',
        regions: {
            'New South Wales': 'Sydney|Newcastle|Wollongong|Byron Bay',
            Victoria: 'Melbourne|Geelong|Ballarat',
            Queensland: 'Brisbane|Gold Coast|Sunshine Coast|Cairns',
            'Western Australia': 'Perth|Fremantle',
            'South Australia': 'Adelaide',
            Tasmania: 'Hobart|Launceston',
            'Australian Capital Territory': 'Canberra',
            'Northern Territory': 'Darwin',
        },
    },
    {
        name: 'Ireland',
        regionLabel: 'Region',
        regions: { All: 'Dublin|Cork|Galway|Limerick|Kilkenny' },
    },
    {
        name: 'New Zealand',
        regionLabel: 'Region',
        regions: {
            All: 'Auckland|Wellington|Christchurch|Queenstown|Hamilton',
        },
    },
    {
        name: 'Germany',
        regionLabel: 'Region',
        regions: { All: 'Berlin|Munich|Hamburg|Frankfurt|Cologne|Stuttgart' },
    },
    {
        name: 'France',
        regionLabel: 'Region',
        regions: { All: 'Paris|Lyon|Marseille|Nice|Bordeaux|Toulouse' },
    },
    {
        name: 'Spain',
        regionLabel: 'Region',
        regions: { All: 'Madrid|Barcelona|Valencia|Seville|Malaga|Marbella' },
    },
    {
        name: 'Italy',
        regionLabel: 'Region',
        regions: { All: 'Rome|Milan|Florence|Venice|Naples|Bologna' },
    },
    {
        name: 'Netherlands',
        regionLabel: 'Region',
        regions: { All: 'Amsterdam|Rotterdam|Utrecht|The Hague|Eindhoven' },
    },
    {
        name: 'United Arab Emirates',
        regionLabel: 'Emirate',
        regions: { All: 'Dubai|Abu Dhabi|Sharjah' },
    },
    {
        name: 'Singapore',
        regionLabel: 'Region',
        regions: { All: 'Singapore' },
    },
    {
        name: 'India',
        regionLabel: 'Region',
        regions: {
            All: 'Mumbai|Delhi|Bengaluru|Hyderabad|Chennai|Pune|Goa|Jaipur',
        },
    },
    {
        name: 'Mexico',
        regionLabel: 'Region',
        regions: { All: 'Mexico City|Guadalajara|Monterrey|Cancun|Tulum' },
    },
];

/** Every other country, by ISO code: the names come from the browser. */
const CODES =
    'AD AE AF AG AL AM AO AR AT AU AZ BA BB BD BE BF BG BH BI BJ BN BO BR BS BT BW BY BZ CA CD CF CG CH CI CL CM CN CO CR CU CV CY CZ DE DJ DK DM DO DZ EC EE EG ER ES ET FI FJ FM FR GA GB GD GE GH GM GN GQ GR GT GW GY HK HN HR HT HU ID IE IL IN IQ IR IS IT JM JO JP KE KG KH KI KM KN KP KR KW KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MG MH MK ML MM MN MR MT MU MV MW MX MY MZ NA NE NI NL NO NP NR NZ OM PA PE PG PH PK PL PR PS PT PW PY QA RO RS RU RW SA SB SC SD SE SG SI SK SL SM SN SO SR SS ST SV SY SZ TD TG TH TJ TL TM TN TO TR TT TV TW TZ UA UG US UY UZ VA VC VE VN VU WS YE ZA ZM ZW';

const names = new Intl.DisplayNames(['en'], { type: 'region' });

export const COUNTRY_NAMES: string[] = [
    ...new Set([
        ...COUNTRIES.map((country) => country.name),
        ...CODES.split(' ').map((code) => names.of(code) ?? code),
    ]),
].sort((a, b) => a.localeCompare(b));

/** The United States first, then any the person already uses, then the rest. */
export function countryOptions(
    current: string,
): { value: string; label: string }[] {
    return [...new Set(['United States', current, ...COUNTRY_NAMES])]
        .filter(Boolean)
        .map((name) => ({ value: name, label: name }));
}

export type Place = {
    country: string;
    region: string;
    city: string;
    area: string;
};

const ALIASES: Record<string, string> = {
    usa: 'United States',
    us: 'United States',
    'united states of america': 'United States',
    uk: 'United Kingdom',
    uae: 'United Arab Emirates',
};

const same = (a: string, b: string): boolean =>
    a.toLowerCase() === b.toLowerCase();

const countryName = (name: string): string | undefined => {
    const wanted = ALIASES[name.toLowerCase()] ?? name;

    return COUNTRY_NAMES.find((item) => same(item, wanted));
};

/** What we know about a country; most have no cities to suggest. */
export const findCountry = (name: string): Country =>
    COUNTRIES.find((country) => same(country.name, name)) ?? {
        name,
        regionLabel: '',
        regions: { All: '' },
    };

/** Countries with a single "All" region do not ask for one. */
export const hasRegions = (country: Country): boolean =>
    !('All' in country.regions);

export function citiesFor(country: Country, region: string): string[] {
    const list = hasRegions(country)
        ? country.regions[region]
        : country.regions.All;

    return list ? list.split('|') : [];
}

export function formatPlace(place: Place): string {
    // A search needs a town: a whole state or country returns a poor mix.
    if (!place.city.trim()) {
        return '';
    }

    return [place.area, place.city, place.region, place.country]
        .map((part) => part.trim())
        .filter(Boolean)
        .join(', ');
}

/** Whether a word is a US state or a city we know there. */
function isAmerican(part: string): boolean {
    return Object.entries(findCountry('United States').regions).some(
        ([state, cities]) =>
            same(state, part) ||
            cities.split('|').some((city) => same(city, part)),
    );
}

/** Turns "Austin, United States" back into the boxes it came from. */
export function parsePlace(text: string): Place {
    const empty: Place = {
        country: 'United States',
        region: '',
        city: '',
        area: '',
    };
    const parts = text
        .split(',')
        .map((part) => part.trim())
        .filter(Boolean);

    if (!parts.length) {
        return empty;
    }

    const last = parts[parts.length - 1];
    let name = countryName(last);

    if (name) {
        parts.pop();
    } else if (parts.length > 1 && !isAmerican(last)) {
        // A country spelt their own way is kept as they wrote it.
        name = parts.pop();
    }

    const country = findCountry(name ?? empty.country);
    let region = '';

    if (hasRegions(country) && parts.length) {
        const end = parts[parts.length - 1];
        const named = Object.keys(country.regions).find((item) =>
            same(item, end),
        );

        // "New York" is both a state and a city: a lone one means the city.
        if (
            named &&
            (parts.length > 1 || !citiesFor(country, named).includes(named))
        ) {
            region = named;
            parts.pop();
        }
    }

    const city = parts.pop() ?? '';

    if (!region && city && hasRegions(country)) {
        region =
            Object.keys(country.regions).find((item) =>
                citiesFor(country, item).some((value) => same(value, city)),
            ) ?? '';
    }

    return {
        country: country.name,
        region,
        city,
        area: parts.join(', '),
    };
}
