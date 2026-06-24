import { useState } from 'react'

const SUGGESTIONS = ['pasta', 'latte', 'pane', 'pomodori', 'mozzarella', 'olio', 'burro', 'uova', 'yogurt', 'prosciutto']

export default function ShoppingList({ items, onChange }) {
  const [input, setInput] = useState('')

  const addItem = () => {
    const val = input.trim().toLowerCase()
    if (!val || items.includes(val)) return
    onChange([...items, val])
    setInput('')
  }

  const removeItem = (item) => onChange(items.filter(i => i !== item))

  const handleKey = (e) => {
    if (e.key === 'Enter') addItem()
  }

  const addSuggestion = (s) => {
    if (!items.includes(s)) onChange([...items, s])
  }

  return (
    <div className="shopping-list">
      <h2>La tua lista della spesa</h2>

      <div className="input-row">
        <input
          type="text"
          value={input}
          onChange={e => setInput(e.target.value)}
          onKeyDown={handleKey}
          placeholder="Es: pasta, latte, pomodori…"
          className="item-input"
          list="suggestions"
        />
        <datalist id="suggestions">
          {SUGGESTIONS.map(s => <option key={s} value={s} />)}
        </datalist>
        <button onClick={addItem} className="add-btn" disabled={!input.trim()}>
          + Aggiungi
        </button>
      </div>

      {items.length > 0 ? (
        <ul className="items-list">
          {items.map(item => (
            <li key={item} className="item-tag">
              <span>{item}</span>
              <button
                onClick={() => removeItem(item)}
                className="remove-btn"
                aria-label={`Rimuovi ${item}`}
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
              <button key={s} className="suggestion-chip" onClick={() => addSuggestion(s)}>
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
