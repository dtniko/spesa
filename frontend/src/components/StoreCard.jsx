import { useState } from 'react'

const MEDALS = ['🥇', '🥈', '🥉']

export default function StoreCard({ result, rank, totalItems }) {
  const [expanded, setExpanded] = useState(rank === 1)
  const { store, matched_count, total_price, coverage_percent, matched, unmatched } = result

  const medal       = MEDALS[rank - 1] ?? `#${rank}`
  const badgeClass  = coverage_percent === 100 ? 'full' : coverage_percent >= 50 ? 'partial' : 'low'
  const isBest      = rank === 1

  return (
    <div className={`store-card${isBest ? ' store-card--best' : ''}`}>
      <button className="store-card-header" onClick={() => setExpanded(e => !e)}>
        <span className="store-rank">{medal}</span>

        <div className="store-info">
          <h3>{store.name}</h3>
          {store.address && <p className="store-address">📍 {store.address}</p>}
        </div>

        <div className="store-stats">
          <div className="stat">
            <span className="stat-value">{matched_count}/{totalItems}</span>
            <span className="stat-label">offerte</span>
          </div>
          {total_price > 0 && (
            <div className="stat">
              <span className="stat-value">€{total_price.toFixed(2)}</span>
              <span className="stat-label">totale</span>
            </div>
          )}
          <span className={`coverage-badge coverage-badge--${badgeClass}`}>
            {coverage_percent}%
          </span>
          <span className="expand-icon">{expanded ? '▲' : '▼'}</span>
        </div>
      </button>

      {expanded && (
        <div className="store-card-body">
          <ul className="offer-list">
            {matched.map(({ item, offer }) => (
              <li key={item} className="offer-item offer-item--found">
                <span className="offer-check">✓</span>
                <span className="offer-term">{item}</span>
                <span className="offer-arrow">→</span>
                <span className="offer-title">{offer.title}</span>
                <span className="offer-meta">
                  {offer.price
                    ? <strong className="offer-price">€{parseFloat(offer.price).toFixed(2)}</strong>
                    : null}
                  {offer.expiration_date
                    ? <span className="offer-expiry"> · fino al {offer.expiration_date}</span>
                    : null}
                  {offer.brand?.name
                    ? <span className="offer-brand"> · {offer.brand.name}</span>
                    : null}
                </span>
              </li>
            ))}
            {unmatched.map(item => (
              <li key={item} className="offer-item offer-item--missing">
                <span className="offer-check">✗</span>
                <span className="offer-term">{item}</span>
                <span className="offer-missing">nessuna offerta trovata</span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  )
}
