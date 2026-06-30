import { useState, useEffect, useRef } from 'react'
import { offerImageUrl } from '../utils/image'

const SUGGESTIONS = ['pasta', 'latte', 'pane', 'pomodori', 'mozzarella', 'olio', 'burro', 'uova', 'yogurt', 'prosciutto']

// Item di categoria: "[Latte]"
export const isCategoryItem = (item) => item.startsWith('[') && item.endsWith(']')
export const itemLabel      = (item) => isCategoryItem(item) ? item.slice(1, -1) : item

function groupByCategory(results) {
  const map = new Map()
  for (const r of results) {
    const cat = r.category_name || 'Altro'
    if (!map.has(cat)) map.set(cat, [])
    map.get(cat).push(r)
  }
  return Array.from(map, ([category, items]) => ({ category, items }))
}

export default function ShoppingList({ items, onChange, cityId }) {
  const [input, setInput]         = useState('')
  const [dropdown, setDropdown]   = useState([])
  const [searching, setSearching] = useState(false)
  const [showDrop, setShowDrop]   = useState(false)
  const debounceRef               = useRef(null)
  const wrapRef                   = useRef(null)

  useEffect(() => {
    const q = input.trim()
    if (!q || q.length < 2 || !cityId) {
      setDropdown([])
      setShowDrop(false)
      return
    }

    clearTimeout(debounceRef.current)
    debounceRef.current = setTimeout(async () => {
      setSearching(true)
      try {
        const res  = await fetch(`/api/search?q=${encodeURIComponent(q)}&city_id=${cityId}`)
        const data = await res.json()
        setDropdown(data.results ?? [])
        setShowDrop(true)
      } catch {
        setDropdown([])
      } finally {
        setSearching(false)
      }
    }, 300)
  }, [input, cityId])

  useEffect(() => {
    const handler = (e) => {
      if (wrapRef.current && !wrapRef.current.contains(e.target)) setShowDrop(false)
    }
    document.addEventListener('mousedown', handler)
    return () => document.removeEventListener('mousedown', handler)
  }, [])

  const addItem = (val) => {
    if (!val || items.includes(val)) { setInput(''); return }
    onChange([...items, val])
    setInput('')
    setShowDrop(false)
  }

  const addRaw        = () => addItem(input.trim().toLowerCase())
  const addSpecific   = (title) => addItem(title.toLowerCase())
  const addCategory   = (cat)   => addItem(`[${cat}]`)
  const removeItem    = (item)  => onChange(items.filter(i => i !== item))

  const handleKey = (e) => {
    if (e.key === 'Enter') addRaw()
    if (e.key === 'Escape') setShowDrop(false)
  }

  return (
    <div className="shopping-list">
      <h2>La tua lista della spesa</h2>

      <div className="input-row" ref={wrapRef}>
        <div className="product-search">
          <input
            type="text"
            value={input}
            onChange={e => setInput(e.target.value)}
            onKeyDown={handleKey}
            onFocus={() => dropdown.length > 0 && setShowDrop(true)}
            placeholder={cityId ? 'Cerca prodotto o categoria…' : 'Es: pasta, latte, pomodori…'}
            className="item-input"
          />
          {searching && <span className="product-search-spinner" />}

          {showDrop && dropdown.length > 0 && (
            <ul className="product-dropdown">
              {groupByCategory(dropdown).map(({ category, items: groupItems }) => (
                <li key={category} className="product-group">
                  <button
                    className="product-group-label product-group-label--btn"
                    onMouseDown={() => addCategory(category)}
                    title={`Aggiungi categoria "${category}"`}
                  >
                    <span>📂 {category}</span>
                    <span className="product-group-add">+ aggiungi categoria</span>
                  </button>
                  <ul className="product-group-list">
                    {groupItems.map(r => (
                      <li
                        key={r.id}
                        className="product-option"
                        onMouseDown={() => addSpecific(r.title)}
                      >
                        <ProductThumb imagesPath={r.images_path} image={r.image} size={36} />
                        <span className="product-option-title">{r.title}</span>
                        {r.price && (
                          <span className="product-option-price">€{parseFloat(r.price).toFixed(2)}</span>
                        )}
                      </li>
                    ))}
                  </ul>
                </li>
              ))}
            </ul>
          )}
        </div>

        <button onClick={addRaw} className="add-btn" disabled={!input.trim()}>
          + Aggiungi
        </button>
      </div>

      {items.length > 0 ? (
        <ul className="items-list">
          {items.map(item => (
            <li key={item} className={`item-tag${isCategoryItem(item) ? ' item-tag--category' : ''}`}>
              {isCategoryItem(item) && <span className="item-tag-icon">📂</span>}
              <span>{itemLabel(item)}</span>
              <button
                onClick={() => removeItem(item)}
                className="remove-btn"
                aria-label={`Rimuovi ${itemLabel(item)}`}
              >×</button>
            </li>
          ))}
        </ul>
      ) : (
        <div className="empty-state">
          <p className="empty-hint">Aggiungi i prodotti che vuoi trovare in offerta.</p>
          <div className="suggestions-row">
            <span className="suggestions-label">Prova con:</span>
            {SUGGESTIONS.slice(0, 6).map(s => (
              <button key={s} className="suggestion-chip" onClick={() => addItem(s)}>
                {s}
              </button>
            ))}
          </div>
        </div>
      )}

      {items.length > 0 && (
        <p className="items-count">{items.length} prodotto{items.length !== 1 ? 'i' : ''} nella lista</p>
      )}
    </div>
  )
}

export function ProductThumb({ imagesPath, image, size = 40 }) {
  const [broken, setBroken] = useState(false)
  const url = offerImageUrl(imagesPath, image)

  if (!url || broken) {
    return <span className="product-thumb-placeholder" style={{ width: size, height: size }} />
  }

  return (
    <img
      src={url}
      alt=""
      width={size}
      height={size}
      className="product-thumb"
      onError={() => setBroken(true)}
    />
  )
}
