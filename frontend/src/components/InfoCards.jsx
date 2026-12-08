import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { useApp } from '../store/AppStore'
import { api } from '../lib/api'
import Odometer from './Odometer'
import AdSlot from './AdSlot'
import ToolIcon from './ToolIcon'

function Card({ title, children }) {
  const { site } = useApp()
  return (
    <article className="info-card card">
      <h2>
        {site.favicon_url && <img src={site.favicon_url} alt="" className="info-icon" width="30" height="30" loading="lazy" decoding="async" />}
        {title}
      </h2>
      {children}
    </article>
  )
}

export default function InfoCards() {
  const { site, t, openDialog, boot } = useApp()
  const [stats, setStats] = useState(null)
  const name = site.site_name
  const showStats = site.show_stats === '1'

  useEffect(() => {
    if (!showStats) return
    let alive = true
    const load = () => api.get('/stats').then((s) => alive && setStats(s)).catch(() => {})
    load()
    const id = setInterval(load, 30000)
    return () => {
      alive = false
      clearInterval(id)
    }
  }, [showStats])

  if (site.show_info_cards !== '1') return null
  const tools = boot.tools || []

  return (
    <section className="info-grid">
      <Card title={t('What is the wheel spinner for?')}>
        <p>{t('People find new uses for the wheel every day. A few favourites:')}</p>
        <ul>
          <li>{t('Teachers: pick which student answers next, forms groups or chooses the next topic.')}</li>
          <li>{t('Shops and brands: draw the winner of a giveaway or a lucky-customer prize live.')}</li>
          <li>{t('Events and webinars: choose a lucky winner among attendees who filled in the survey.')}</li>
          <li>{t('Teams at work: decide who speaks first in stand-up or who presents next.')}</li>
          <li>{t('Too many to-dos? Put them on the wheel and let it choose where to start.')}</li>
          <li>{t('Parties and game nights: decide who goes first, truth or dare, or the next challenge.')}</li>
          <li>{t("Can't agree on dinner? Spin and let the wheel settle it.")}</li>
        </ul>
      </Card>

      <Card title={t('Wheel features')}>
        <p>{t('{name} gives you a fast, flexible wheel spinner with every feature free.').replace('{name}', name)}</p>
        <ul>
          <li><strong>{t('Weighted entries')}:</strong> {t('make some slices bigger and more likely in Advanced mode.')}</li>
          <li><strong>{t('Multiple wheels')}:</strong> {t('run several wheels side by side and spin them together.')}</li>
          <li><strong>{t('Images')}:</strong> {t('add pictures to entries, the centre of the wheel or the background.')}</li>
          <li><strong>{t('Sounds and confetti')}:</strong> {t('ticking, drum roll, applause, fanfare and more.')}</li>
          <li><strong>{t('Share links')}:</strong> {t('create a short link anyone can open and spin.')}</li>
          <li><strong>{t('Save and open')}:</strong> {t('keep wheels in your free account or download them as a file.')}</li>
          <li><strong>{t('Google Sheets import')}:</strong> {t('load hundreds of names in seconds.')}</li>
          <li><strong>{t('API and embedding')}:</strong> {t('put a wheel on your own site or stream.')}</li>
          <li><strong>{t('Many languages')}:</strong> {t('use the site in your own language.')}</li>
        </ul>
      </Card>

      <AdSlot place="tool" className="grid-ad" />

      <Card title={t('How does the wheel pick a result?')}>
        <p>{t('Every result comes from your browser’s built-in secure random number generator (the Web Crypto API, crypto.getRandomValues), not Math.random(). The winner is chosen first, then the animation lands the pointer on it. Each entry’s chance matches its share of the wheel, so equal entries have equal chances.')}</p>
        <p className="muted">{t('Random does not mean evenly spread: over a few spins the same entry can win twice in a row. Use the test below to see how results even out over thousands of spins.')}</p>
        <button className="btn btn-primary" onClick={() => openDialog('fairness')}>
          {t('Run 7,000 spins')}
        </button>
        <p>
          <strong>{t('Same result twice?')}</strong> {t('That is normal - each spin is independent, like flipping a coin, so the same result can come up again. To avoid repeats, remove the winner after each spin.')}
        </p>
      </Card>

      <Card title={t('How to use the wheel spinner')}>
        <p>{t('Type your entries in the box to the right of the wheel, one per line. Click the wheel to spin and get a random winner. Use Customize at the top of the page to change colours, sounds and spin time.')}</p>
        <p>
          <Link to="/page/faq">{t('Read the FAQ')}</Link>
        </p>
      </Card>

      <Card title={t('Ready-made wheels for every decision')}>
        <p>{t('Not every choice is about names. Open a wheel that is already set up and spin in one click:')}</p>
        <ul>
          <li><Link to="/yes-no-wheel">{t('Yes or No Wheel')}</Link> – {t('a quick answer when you are stuck on a simple choice.')}</li>
          <li><Link to="/number-picker">{t('Random Number Generator')}</Link> – {t('raffle tickets, seat numbers and maths games.')}</li>
          <li><Link to="/team-picker">{t('Team Picker')}</Link> – {t('split a list of names into fair random teams or groups.')}</li>
          <li><Link to="/polling-wheel">{t('Polling Wheel')}</Link> – {t('let a group vote from their phones and watch the results live.')}</li>
          <li><Link to="/truth-or-dare-wheel">{t('Truth or Dare Wheel')}</Link> – {t('family-friendly questions and dares for parties.')}</li>
          <li><Link to="/what-to-eat-wheel">{t('What Should I Eat Wheel')}</Link> – {t('end the daily “what’s for dinner?” debate.')}</li>
        </ul>
      </Card>

      <Card title={t('Random name picker for classrooms')}>
        <p>{t('Teachers use the wheel to choose who answers next, so every student has an equal chance and stays ready. Paste your class list once, save the wheel, and press Remove after each pick until everyone has had a turn. You can also assign weekly classroom jobs, choose presentation order or split the class into groups with the Team Picker. First names or initials are enough – the list stays in your browser unless you save or share it.')}</p>
        <Link to="/blog/random-name-picker-for-teachers">{t('20 classroom ideas')}</Link>
      </Card>

      <Card title={t('Tips for a fair giveaway or raffle')}>
        <ol>
          <li>{t('Clean the list first: remove duplicates and entries that broke your rules.')}</li>
          <li>{t('Show the full list on screen before you spin.')}</li>
          <li>{t('Spin live – on a stream, a video call or a screen recording.')}</li>
          <li>{t('Press Remove after each winner if one person can only win once.')}</li>
          <li>{t('Share the wheel link so everyone can see which entries were included.')}</li>
        </ol>
        <Link to="/blog/random-giveaway-winner-picker">{t('Giveaway guide')}</Link>
      </Card>

      <Card title={t('Why spin a wheel instead of drawing from a hat?')}>
        <p>{t('A hat needs paper slips, can lose names and happens out of sight. An online wheel is faster and easier to trust: everyone sees every entry, the spin happens on screen, and the result is chosen by a secure random generator rather than by a hand that might peek. You can also run the same draw again next week in one click, remove winners automatically and keep a record of every result.')}</p>
      </Card>

      <Card title={t('10 ideas to try today')}>
        <ol>
          <li>{t('Choose who answers the next question in class.')}</li>
          <li>{t('Pick the winner of a comment giveaway.')}</li>
          <li>{t('Decide the order of presentations or stand-up speakers.')}</li>
          <li>{t('Assign weekly chores at home or in a shared flat.')}</li>
          <li>{t('Pick tonight’s film or dinner.')}</li>
          <li>{t('Choose a challenge for a game night or live stream.')}</li>
          <li>{t('Draw Secret Santa pairs for the office.')}</li>
          <li>{t('Pick a random country or state for a geography quiz.')}</li>
          <li>{t('Choose a workout or a dance move for a fitness break.')}</li>
          <li>{t('Settle a tie with a quick yes or no.')}</li>
        </ol>
      </Card>

      <Card title={t('Add names in seconds')}>
        <p>{t('Copy a column from Excel or Google Sheets and paste it straight into the entries box – each line becomes a slice. Large lists can be imported directly from a Google Sheet. When the wheel is ready, save it to your free account, download it as a file, or create a share link so others can open the same wheel.')}</p>
      </Card>

      <Card title={t('Make the wheel your own')}>
        <p>{t('Open Customize to change the colours, add a background or centre image, pick a sound and set how long the wheel spins. Add a title for your audience, switch to dark mode for streams, or go fullscreen on a projector. Need two decisions at once? Add a second wheel – for example names and tasks – and spin both together.')}</p>
      </Card>

      <Card title={t('Quick answers')}>
        <p><strong>{t('Is it free?')}</strong> {t('Yes. Every feature of the wheel is free to use.')}</p>
        <p><strong>{t('Do I need an account?')}</strong> {t('No. You only need a free account to save wheels and open them on another device.')}</p>
        <p><strong>{t('Does it work on phones?')}</strong> {t('Yes. It works in any modern browser on phones, tablets, laptops and smart TVs, with nothing to install.')}</p>
        <p><strong>{t('How many entries can I add?')}</strong> {t('As many as you need – hundreds or even thousands. Every entry keeps an equal chance, even when there are too many to show every name on the wheel.')}</p>
        <p><strong>{t('Can the winner be removed automatically?')}</strong> {t('Yes. In Customize, turn on automatic removal and each winner leaves the wheel after the spin.')}</p>
        <p><strong>{t('Can I put the wheel on my website?')}</strong> {t('Yes. Use Share to get embed code for your site or a stream link for OBS and Streamlabs.')}</p>
      </Card>

      {showStats && (
        <Card title={`${t('Activity in')} ${stats?.year || new Date().getFullYear()}`}>
          <p className="muted">{t('Wheel spins')}</p>
          <div className="stat-big">
            <Odometer value={stats?.spins || 0} />
          </div>
          <p className="muted">{t('Hours of spinning')}</p>
          <div className="stat-big">
            <Odometer value={stats?.hours || 0} />
          </div>
        </Card>
      )}

      <Card title={t('Can I use the wheel in OBS or Streamlabs?')}>
        <p>{t('Yes. Share your wheel, then add its embed link as a browser source in your streaming software.')}</p>
        <ul>
          <li>{t('Viewer giveaways from your chat')}</li>
          <li>{t('Random in-game challenges and handicaps')}</li>
          <li>{t('Character, class or loadout randomisers')}</li>
        </ul>
        <Link to="/page/streaming">{t('Streaming guide')}</Link>
      </Card>

      <Card title={t('Is my data private?')}>
        <p>{t('The wheel you are editing stays in your browser. Nothing is uploaded unless you save it to your account or create a share link.')}</p>
        <Link to="/page/privacy">{t('Privacy policy')}</Link>
      </Card>

      {site.ads_enabled === '1' && site.ads_closable !== '0' && (
        <Card title={t('Can I close the ads?')}>
          <p>{t('Ads keep this site free. Press the × next to "Close ads" and they disappear for the rest of your visit.')}</p>
        </Card>
      )}

      {tools.length > 0 && (
        <Card title={t('More pickers')}>
          <div className="tool-chips">
            {tools.map((tool) => (
              <Link key={tool.slug} to={`/${tool.slug}`} className="tool-chip">
                <span><ToolIcon icon={tool.emoji} /></span> {tool.name}
              </Link>
            ))}
          </div>
        </Card>
      )}
    </section>
  )
}
