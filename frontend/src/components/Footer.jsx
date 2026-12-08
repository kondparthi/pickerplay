import { Link } from 'react-router-dom'
import { useApp } from '../store/AppStore'
import Icon from './Icon'
import { openCookieSettings } from './CookieBanner'

export default function Footer() {
  const { boot, site, openDialog, t } = useApp()
  const pages = boot.pages || []
  return (
    <footer className="footer">
      {/* Tool links row removed at the client's request (Dec 2026) – tools stay in the Pickers menu. */}
      <div className="footer-links">
        {pages.map((p) => (
          <Link key={p.slug} to={p.slug === 'blog' ? '/blog' : `/page/${p.slug}`}>
            <Icon name={p.icon || 'file'} size={16} /> <span>{t(p.title)}</span>
          </Link>
        ))}
        <Link to="/contact">
          <Icon name="mail" size={16} /> <span>{t('Contact us')}</span>
        </Link>
        <button className="linkish" onClick={() => openDialog('feedback')}>
          <Icon name="feedback" size={16} /> <span>{t('Feedback')}</span>
        </button>
        {site.cookie_enabled === '1' && (
          <button className="linkish" onClick={openCookieSettings}>
            <Icon name="shield" size={16} /> <span>{t('Cookie settings')}</span>
          </button>
        )}
      </div>
      {site.disclaimer_enabled !== '0' && site.disclaimer_text && <p className="footer-disclaimer">{site.disclaimer_text}</p>}
      <div className="footer-meta">
        <span>{site.copyright}</span>
        {site.contact_email && <a href={`mailto:${site.contact_email}`}>{site.contact_email}</a>}
      </div>
    </footer>
  )
}
