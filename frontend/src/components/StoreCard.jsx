import { useState } from 'react'
import { ProductThumb, isCategoryItem, itemLabel } from './ShoppingList'

const MEDALS = ['🥇', '🥈', '🥉']

export default function StoreCard({ result, rank, totalItems }) {
  const [expanded, setExpanded]   = useState(rank === 1)
  const [openAlt, setOpenAlt]     = useState(null)   // item name whose alternatives are open
  const [selections, setSelections] = useState({})   // { [item]: offerIndex } default 0 = best

  const { store, matched_count, coverage_percent, matched, unmatched } = result

  const medal      = MEDALS[rank - 1] ?? `#${rank}`
  const badgeClass = coverage_percent === 100 ? 'full' : coverage_percent >= 50 ? 'partial' : 'low'
  const isBest     = rank === 1

  const getSelectedOffer = ({ item, offer, candidates }) => {
    const idx = selections[item] ?? 0
    if (idx === 0) return offer
    return candidates?.[idx - 1] ?? offer
  }

  const computedTotal = matched.reduce((sum, m) => {
    const o = getSelectedOffer(m)
    return sum + (parseFloat(o.price) || 0)
  }, 0)

  const selectAlt = (item, idx) => {
    setSelections(s => ({ ...s, [item]: idx }))
    setOpenAlt(null)
  }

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
          {computedTotal > 0 && (
            <div className="stat">
              <span className="stat-value">€{computedTotal.toFixed(2)}</span>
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
            {matched.map((m) => {
              const { item, candidates = [] } = m
              const selIdx   = selections[item] ?? 0
              const offer    = getSelectedOffer(m)
              const altOpen  = openAlt === item
              const allOpts  = [m.offer, ...candidates]

              return (
                <li key={item} className="offer-item offer-item--found">
                  <span className="offer-check">✓</span>
                  <span className={`offer-term${isCategoryItem(item) ? ' offer-term--category' : ''}`}>
                    {isCategoryItem(item) && <span className="offer-term-icon">📂</span>}
                    {itemLabel(item)}
                  </span>
                  <span className="offer-arrow">→</span>

                  <ProductThumb imagesPath={offer.images_path} image={offer.image} size={38} />

                  <div className="offer-detail">
                    <span className="offer-title">{offer.title}</span>
                    <span className="offer-meta">
                      {offer.price && (
                        <strong className="offer-price">€{parseFloat(offer.price).toFixed(2)}</strong>
                      )}
                      {offer.expiration_date && (
                        <span className="offer-expiry"> · fino al {offer.expiration_date}</span>
                      )}
                      {offer.brand?.name && (
                        <span className="offer-brand"> · {offer.brand.name}</span>
                      )}
                    </span>
                  </div>

                  {candidates.length > 0 && (
                    <div className="alt-wrap">
                      <button
                        className="alt-toggle"
                        onClick={() => setOpenAlt(altOpen ? null : item)}
                      >
                        {candidates.length} alt. {altOpen ? '▲' : '▼'}
                      </button>

                      {altOpen && (
                        <ul className="alt-list">
                          {allOpts.map((o, idx) => (
                            <li
                              key={o.id + '-' + idx}
                              className={`alt-option${selIdx === idx ? ' alt-option--selected' : ''}`}
                              onClick={() => selectAlt(item, idx)}
                            >
                              <ProductThumb imagesPath={o.images_path} image={o.image} size={30} />
                              <span className="alt-title">{o.title}</span>
                              {o.price && (
                                <span className="alt-price">€{parseFloat(o.price).toFixed(2)}</span>
                              )}
                              {selIdx === idx && <span className="alt-check">✓</span>}
                            </li>
                          ))}
                        </ul>
                      )}
                    </div>
                  )}
                </li>
              )
            })}

            {unmatched.map(item => (
              <li key={item} className="offer-item offer-item--missing">
                <span className="offer-check">✗</span>
                <span className={`offer-term${isCategoryItem(item) ? ' offer-term--category' : ''}`}>
                  {isCategoryItem(item) && <span className="offer-term-icon">📂</span>}
                  {itemLabel(item)}
                </span>
                <span className="offer-missing">nessuna offerta trovata</span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  )
}
