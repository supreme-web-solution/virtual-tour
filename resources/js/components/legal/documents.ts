export type LegalSection = { heading: string; body: string[] };

export type LegalDocument = {
    title: string;
    updated: string;
    intro: string;
    sections: LegalSection[];
};

/** Both documents are written for Tourverse as it works today. */
export function legalDocument(
    kind: 'terms' | 'privacy',
    app: string,
    email: string,
): LegalDocument {
    return kind === 'terms' ? terms(app, email) : privacy(app, email);
}

function terms(app: string, email: string): LegalDocument {
    return {
        title: 'Terms of Service',
        updated: 'December 17, 2026',
        intro: `These terms are the agreement between you and ${app} about your use of ${app}. By creating an account or using ${app} you agree to them.`,
        sections: [
            {
                heading: 'Your account',
                body: [
                    'You must give accurate details, keep your password safe and tell us if you think someone else has used your account. You are responsible for what happens under your account, including what the people you invite to your workspace do.',
                    'You must be old enough to enter a contract where you live, or be acting for a business that is.',
                ],
            },
            {
                heading: 'What you can do with the service',
                body: [
                    `${app} lets you create virtual tours, photos and videos, find and manage prospects and clients, send proposals and invoices, and publish a website for your business.`,
                    'You may use it for lawful business purposes. You may not use it to break the law, to send spam or unsolicited bulk email, to harass anyone, to upload material you have no right to use, or to try to damage or get around the service.',
                ],
            },
            {
                heading: 'Your content',
                body: [
                    'You keep ownership of the photos, videos, text and other material you upload or create. You give us permission to store, process and show it as needed to run the service for you, including showing your public tours, proposals and website to the people you share them with.',
                    'You promise you have the right to use everything you upload, including the right to photograph and publish the places and people in it.',
                ],
            },
            {
                heading: 'AI features and credits',
                body: [
                    'Some features use AI services to write text, plan tours or create and edit images and video. Results can be wrong or unexpected, so check them before you rely on or publish them.',
                    'AI features use credits. Credits come with your plan and have no cash value. A credit used by a successful action is not refunded; credits held for an action that fails are returned.',
                ],
            },
            {
                heading: 'Plans and payment',
                body: [
                    'Paid plans are subscriptions: your card is charged every month until you cancel. If a free trial is offered, the first charge is taken when it ends unless you cancel before then. You can cancel on the billing page and keep your plan until the end of the time you have paid for.',
                    'If a payment fails we will email you, and your plan stays on for a short grace period. If it is still unpaid after that, your workspace returns to the free plan, and limits on that plan apply.',
                    'Payments are taken by our payment providers, who handle your card details. We do not see or store them. Unless the law says otherwise, payments for a month already started are not refundable.',
                    'We may change plans and prices. A change never affects a month you have already paid for.',
                ],
            },
            {
                heading: 'Money you collect from your own clients',
                body: [
                    `If you connect your own Stripe or PayPal account to collect payment from your clients, those payments go to your account, under your agreement with that provider. ${app} is not a party to the sale between you and your client and does not hold that money.`,
                ],
            },
            {
                heading: 'Emails you send through the service',
                body: [
                    'You are responsible for the emails you send, including making sure you may contact the person and honouring requests to stop. We may limit or stop sending if it looks like misuse.',
                ],
            },
            {
                heading: 'Ending your use',
                body: [
                    'You can stop using the service at any time and ask us to delete your account. We may suspend or end an account that breaks these terms or puts the service or other people at risk, and we will tell you why where we can.',
                ],
            },
            {
                heading: 'Availability and liability',
                body: [
                    `We work to keep ${app} running and to protect your data, but we cannot promise it will always be available or free of errors. The service is provided as it is.`,
                    'To the most the law allows, we are not liable for lost profits, lost business or indirect damage, and our total liability to you for any claim is limited to what you paid us in the three months before it arose. Nothing here limits liability that cannot be limited by law.',
                ],
            },
            {
                heading: 'Changes and contact',
                body: [
                    `We may update these terms. If a change matters, we will tell you before it applies. Questions about these terms can be sent to ${email}.`,
                ],
            },
        ],
    };
}

function privacy(app: string, email: string): LegalDocument {
    return {
        title: 'Privacy Policy',
        updated: 'December 17, 2026',
        intro: `This explains what personal information ${app} collects, why, and the choices you have.`,
        sections: [
            {
                heading: 'What we collect',
                body: [
                    'Your account details: name, email address and password (stored in a scrambled form).',
                    'What you add to the service: photos, videos, tour content, business and client details, prospects, proposals, invoices and messages.',
                    'Usage information: pages you use, device and browser type, IP address, and, for the tours you publish, anonymous visit and engagement figures for the people who view them.',
                    'Billing information: which plan you are on and the result of your payments. Card details go straight to our payment providers and are never stored by us.',
                ],
            },
            {
                heading: 'How we use it',
                body: [
                    `To run ${app}, keep your account secure, send the emails the service needs (such as invitations, receipts and password resets), give support, prevent misuse and improve the product.`,
                    'We do not sell your personal information.',
                ],
            },
            {
                heading: 'Who we share it with',
                body: [
                    'Companies that help us run the service, only as far as needed: hosting, file storage, email delivery, payment providers (Stripe and PayPal), AI providers that process the text and images you ask them to work on, and a business search provider when you use Find businesses.',
                    'People you choose to share with, such as the clients who open your tours, proposals, invoices and website.',
                    'Google, if you connect a Google account to publish your 360° photos: the photos you choose and their map locations are sent to Google Maps, where anyone can see them. We keep the connection and your Google email address until you disconnect. Our use of information received from Google APIs follows the Google API Services User Data Policy, including its Limited Use requirements.',
                    'A map lookup service (OpenStreetMap), which receives the place or address you type when you search by distance.',
                    'Authorities, where the law requires it.',
                ],
            },
            {
                heading: 'Information about other people',
                body: [
                    'If you add information about your prospects and clients, you are responsible for having a lawful reason to hold it and to contact them. Business details found through Find businesses come from public business listings. Anyone you email can ask you to stop, and every sales email includes a way to unsubscribe.',
                ],
            },
            {
                heading: 'Cookies',
                body: [
                    'We use the cookies needed to keep you signed in and to remember settings such as light or dark mode. Published tours may record anonymous views so their owner can see how the tour performs.',
                ],
            },
            {
                heading: 'How long we keep it',
                body: [
                    'We keep your information while your account is open. When you delete content or your account we remove it, except what we must keep for legal or accounting reasons, which is kept only as long as needed.',
                ],
            },
            {
                heading: 'Your choices',
                body: [
                    `You can see and correct your details in your settings. You can ask for a copy of your information, or for it to be deleted, by emailing ${email}. Depending on where you live you may have further rights, and you can complain to your local data protection authority.`,
                ],
            },
            {
                heading: 'Security',
                body: [
                    'We protect your information with encryption in transit, encrypted storage of sensitive keys, and access controls. No system is completely secure, so please use a strong, unique password.',
                ],
            },
            {
                heading: 'Changes and contact',
                body: [
                    `We may update this policy and will tell you about changes that matter. Questions can be sent to ${email}.`,
                ],
            },
        ],
    };
}
