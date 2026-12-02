import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { config } from '../config'
import { allMatches } from '../lib/matches'
import { useDB } from '../lib/data'

const formats = [
  ['01', 'Титульный партнёр', 'Название бренда в сезоне, турнире или отдельной дисциплине.'],
  ['02', 'Партнёр трансляций', 'Логотипы, lower-third, упоминания ведущих и брендированные рубрики.'],
  ['03', 'Призовой партнёр', 'Призы, MVP, специальные номинации и активности для участников.'],
  ['04', 'Технологический партнёр', 'Оборудование, площадка, сервисы, интернет и поддержка матчей.'],
  ['05', 'Карьерный партнёр', 'Стажировки, вакансии, образовательные события и связь со студентами.'],
  ['06', 'Медиа-партнёр', 'Информационная поддержка, совместные материалы и охват аудитории.'],
] as const

export function Partners() {
  const { db } = useDB()
  const [kind, setKind] = useState('Титульный партнёр')
  const [sent, setSent] = useState(false)
  const stats = useMemo(() => {
    const played = allMatches(db).filter((m) => m.status === 'finished').length
    return [[String(db.teams.length), 'команд'], [String(db.players.length), 'игроков'], [String(db.tournaments.length), 'турниров'], [String(played), 'матчей сыграно']]
  }, [db])
  const telegram = db.settings?.telegramUrl
  const discord = db.settings?.discordUrl

  const submit = (event: React.FormEvent<HTMLFormElement>) => {
    event.preventDefault()
    const data = new FormData(event.currentTarget)
    const body = [`Формат: ${kind}`, `Компания: ${data.get('company')}`, `Контакт: ${data.get('contact')}`, `Цели: ${data.get('goals')}`].join('\n')
    if (config.contactEmail) window.location.href = `mailto:${config.contactEmail}?subject=${encodeURIComponent('Партнёрство с MSL')}&body=${encodeURIComponent(body)}`
    else { void navigator.clipboard?.writeText(body); setSent(true) }
  }

  return (
    <div className="wrap page partners-page">
      <section className="partners-hero">
        <div>
          <p className="league-kicker">MSL / PARTNERS</p>
          <h1>Партнёрство, которое запускает студенческий киберспорт</h1>
          <p className="league-lead">Помогаем брендам, вузам и технологическим компаниям быть частью соревнований, трансляций и студенческого сообщества — с понятными интеграциями и отчётностью.</p>
          <div className="form-actions"><a className="btn btn-accent" href="#request">Обсудить партнёрство</a><Link className="btn btn-ghost" to="/league">О лиге</Link></div>
        </div>
        <div className="partners-proof">{stats.map(([value, label]) => <div key={label}><b>{value}</b><span>{label}</span></div>)}</div>
      </section>

      <section className="partners-section"><div className="section-head"><h2>Форматы сотрудничества</h2><span className="section-index">01</span></div><div className="partners-grid">
        {formats.map(([number, title, text]) => <article key={title}><span>{number}</span><h3>{title}</h3><p>{text}</p><a href="#request" onClick={() => setKind(title)}>Обсудить формат →</a></article>)}
      </div></section>

      <section className="partners-section partners-value"><div><p className="league-kicker">ЧТО ПОЛУЧАЕТ ПАРТНЁР</p><h2>Не просто логотип в подвале</h2></div><ul><li>брендирование турниров, матчей и трансляций;</li><li>упоминания ведущих, публикации и спецпроекты;</li><li>доступ к командам, игрокам и организаторам;</li><li>призы, MVP, промокоды и офлайн-активации;</li><li>итоговый отчёт по размещениям и интеграциям.</li></ul></section>

      <section className="partners-section" id="request"><div className="section-head"><h2>Обсудим задачу</h2><span className="section-index">02</span></div><div className="partners-request">
        <form className="panel pad form" onSubmit={submit}><label>Компания или проект<input name="company" required placeholder="Название бренда" /></label><label>Контакт для связи<input name="contact" required placeholder="Telegram, email или телефон" /></label><label>Формат<select value={kind} onChange={(e) => setKind(e.target.value)}>{formats.map(([, title]) => <option key={title}>{title}</option>)}</select></label><label>Цель партнёрства<textarea name="goals" rows={4} required placeholder="Что хотите запустить или поддержать?" /></label><button className="btn btn-accent" type="submit">{config.contactEmail ? 'Отправить заявку' : 'Скопировать заявку'}</button>{sent && <p className="ok-text">Заявка скопирована. Отправьте её команде MSL через удобный контакт ниже.</p>}</form>
        <aside className="panel pad partners-contact"><h3>Прямой контакт</h3><p className="muted">Расскажите о задаче — подберём формат, сроки и набор интеграций.</p>{config.contactEmail && <a href={`mailto:${config.contactEmail}`}>{config.contactEmail}</a>}{telegram && <a href={telegram} target="_blank" rel="noreferrer">Telegram →</a>}{discord && <a href={discord} target="_blank" rel="noreferrer">Discord →</a>}{!config.contactEmail && !telegram && !discord && <p className="muted small">Контакты партнёрского отдела скоро появятся.</p>}</aside>
      </div></section>
    </div>
  )
}
