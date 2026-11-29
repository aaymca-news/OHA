{{--
    AAYMCA's Privacy Notice (approved text, 29 Nov 2026), word for word: nothing added, nothing
    left out. Open to everyone, signed in or not, linked from the foot of every page and from the
    cookie notice (#cookies).
--}}
@php
    $link = 'font-semibold text-on-surface underline decoration-[#d3d0c9] underline-offset-2 hover:decoration-on-surface';
@endphp
<x-dynamic-component :component="auth()->check() ? 'layouts.app' : 'layouts.guest'" title="Privacy Notice" :wide="true">
    <article @class([
        'flex flex-col gap-lg text-[0.9375rem] leading-relaxed text-on-surface-variant [&_h2]:text-[1.0625rem] [&_h2]:font-bold [&_h2]:text-on-surface [&_h2]:mb-xs [&_ul]:list-disc [&_ul]:pl-lg [&_ul]:flex [&_ul]:flex-col [&_ul]:gap-xs [&_section]:flex [&_section]:flex-col [&_section]:gap-xs',
        'max-w-[48rem] rounded-2xl border border-[#e7e5e0] bg-surface-container-lowest p-lg' => auth()->check(),
    ])>
        <section>
            <h2>Who we are</h2>
            <p>The Africa Alliance of YMCAs (AAYMCA) is based on State House Crescent, Nairobi, Kenya. We work with YMCA National Movements, young people and partners across Africa.</p>
            <p>We respect your privacy. This notice explains, in simple terms, how we handle your personal information, in line with the Kenya Data Protection Act, 2019.</p>
        </section>

        <section>
            <h2>What information we collect</h2>
            <p>We only collect what we need. This may include:</p>
            <ul>
                <li>your name, email, phone number, organisation and country, when you contact us, sign up for our newsletter or register for an event or programme</li>
                <li>travel and visa details, and any dietary or accessibility needs, when you attend our events</li>
                <li>photos, videos, voice recordings and stories, when you take part in our activities or podcast, with your consent</li>
                <li>basic website usage information, such as pages visited, collected through cookies</li>
            </ul>
        </section>

        <section>
            <h2>How we use your information</h2>
            <p>We use your information to:</p>
            <ul>
                <li>run our programmes, events and assessments</li>
                <li>respond to your messages and send you updates you asked for</li>
                <li>work with YMCA National Movements and partners</li>
                <li>report to our donors, using summary or anonymous data wherever possible</li>
                <li>meet our legal and financial obligations</li>
            </ul>
            <p>We do not sell your personal information.</p>
        </section>

        <section>
            <h2>Who we share it with</h2>
            <p>We share your information only when needed, and only the minimum, with:</p>
            <ul>
                <li>YMCA National Movements and World YMCA, for joint activities</li>
                <li>partners and donors, under written agreements</li>
                <li>trusted service providers, such as email, website, event and travel services, who must keep it safe</li>
                <li>authorities, only where the law requires it</li>
            </ul>
            <p>Some of these may be outside Kenya. When this happens, we make sure your information is properly protected.</p>
        </section>

        <section>
            <h2>Photos and stories</h2>
            <p>We ask for your consent before using photos, videos or stories in which you can be identified. For anyone under 18, we ask a parent or guardian. You can ask us to remove content about you at any time.</p>
        </section>

        <section id="cookies" class="scroll-mt-lg">
            <h2>Cookies</h2>
            <p>Our website uses cookies to work properly and to help us understand how visitors use it. You can accept or decline non-essential cookies, and change your choice in your browser settings at any time.</p>
        </section>

        <section>
            <h2>Keeping your information safe</h2>
            <p>We protect your information with secure systems, passwords and limited access. Only staff who need your information can see it.</p>
        </section>

        <section>
            <h2>How long we keep it</h2>
            <p>We keep your information only as long as we need it, or as long as the law or our agreements require. After that, we delete it securely. You can unsubscribe from our newsletter at any time using the link in every email.</p>
        </section>

        <section>
            <h2>Your rights</h2>
            <p>You have the right to:</p>
            <ul>
                <li>know what information we hold about you and get a copy</li>
                <li>correct information that is wrong</li>
                <li>ask us to delete your information</li>
                <li>object to how we use it, or withdraw your consent</li>
                <li>complain to the Office of the Data Protection Commissioner in Kenya (<a href="https://www.odpc.go.ke" target="_blank" rel="noopener" class="{{ $link }}">odpc.go.ke</a>), or the data protection authority in your country</li>
            </ul>
        </section>

        <section>
            <h2>Contact us</h2>
            <p>For any question or request about your personal information, email <a href="mailto:news@africaymca.org" class="{{ $link }}">news@africaymca.org</a> or write to the Africa Alliance of YMCAs, State House Crescent, Nairobi, Kenya.</p>
        </section>

        <section>
            <h2>Changes to this notice</h2>
            <p>We may update this notice from time to time. The latest version will always be on this page.</p>
        </section>
    </article>
</x-dynamic-component>
