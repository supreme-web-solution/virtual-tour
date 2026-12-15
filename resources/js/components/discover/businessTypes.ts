/**
 * Businesses with a space worth walking through. `market` is the group the
 * prospect is filed under; `query` is what we search Google Maps for. Anything
 * not listed can be typed in.
 */

export type BusinessType = {
    label: string;
    query: string;
    market: string;
};

export type BusinessGroup = {
    name: string;
    types: BusinessType[];
};

const group = (
    name: string,
    market: string,
    types: [label: string, query: string, market?: string][],
): BusinessGroup => ({
    name,
    types: types.map(([label, query, own]) => ({
        label,
        query,
        market: own ?? market,
    })),
});

export const BUSINESS_GROUPS: BusinessGroup[] = [
    group('Property', 'real_estate', [
        ['Real estate agencies', 'real estate agencies'],
        ['Home builders', 'home builders'],
        ['Property managers', 'property management companies'],
        ['Apartment complexes', 'apartment complexes'],
        ['Vacation rentals', 'vacation rentals'],
        ['Offices & coworking', 'office spaces and coworking', 'commercial'],
        ['Warehouses', 'warehouse space for lease', 'commercial'],
    ]),
    group('Stays', 'hotels', [
        ['Hotels', 'hotels'],
        ['Resorts', 'resorts'],
        ['Bed & breakfasts', 'bed and breakfasts'],
        ['Senior living', 'senior living communities', 'other'],
        ['Student housing', 'student housing'],
    ]),
    group('Food & events', 'restaurants', [
        ['Restaurants', 'restaurants'],
        ['Bars & lounges', 'bars and lounges'],
        ['Cafés', 'coffee shops'],
        ['Wedding venues', 'wedding venues'],
        ['Event spaces', 'event venues'],
    ]),
    group('Health & beauty', 'other', [
        ['Gyms & fitness', 'gyms'],
        ['Spas', 'day spas'],
        ['Salons & barbers', 'hair salons and barbershops'],
        ['Dental clinics', 'dental clinics'],
        ['Medical clinics', 'medical clinics'],
        ['Veterinary clinics', 'veterinary clinics'],
    ]),
    group('Education', 'schools', [
        ['Private schools', 'private schools'],
        ['Colleges', 'colleges and universities'],
        ['Daycare & preschool', 'daycare centers and preschools'],
    ]),
    group('Showrooms & shops', 'other', [
        ['Car dealerships', 'car dealerships', 'automotive'],
        ['Boat & RV dealers', 'boat and RV dealers', 'automotive'],
        ['Furniture stores', 'furniture stores'],
        ['Kitchen & bath', 'kitchen and bath showrooms'],
        ['Boutiques', 'boutiques'],
    ]),
    group('Culture & leisure', 'other', [
        ['Museums', 'museums'],
        ['Art galleries', 'art galleries'],
        ['Golf & country clubs', 'golf and country clubs'],
        ['Entertainment centers', 'family entertainment centers'],
        ['Places of worship', 'churches'],
    ]),
];

export const BUSINESS_TYPES: BusinessType[] = BUSINESS_GROUPS.flatMap(
    (item) => item.types,
);
