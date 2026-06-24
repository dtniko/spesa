import { useState, useEffect, useRef } from 'react'

export default function CitySearch({ cityId, onSelect }) {
  const [query, setQuery]       = useState('')
  const [results, setResults]   = useState([])
  const [loading, setLoading]   = useState(false)
  const [open, setOpen]         = useState(false)
  const [selected, setSelected] = useState(null)
  const debounceRef             = useRef(null)
  const wrapperRef              = useRef(null)

  // Close dropdown on outside click
  useEffect(() => {
    const handler = (e) => {
      if (wrapperRef.current && !wrapperRef.current.contains(e.target)) {
        setOpen(false)
      }
    }
    document.addEventListener('mousedown', handler)
    return () => document.removeEventListener('mousedown', handler)
  }, [])

  const search = async (q) => {
    if (q.length < 2) { setResults([]); setOpen(false); return }
    setLoading(true)
    try {
      const res  = await fetch(`/api/cities?q=${encodeURIComponent(q)}`)
      const data = await res.json()
      setResults(data.cities ?? [])
      setOpen((data.cities ?? []).length > 0)
    } catch {
      setResults([])
    } finally {
      setLoading(false)
    }
  }

  const handleChange = (e) => {
    const val = e.target.value
    setQuery(val)
    setSelected(null)
    clearTimeout(debounceRef.current)
    debounceRef.current = setTimeout(() => search(val), 300)
  }

  const handleSelect = (city) => {
    setSelected(city)
    setQuery(city.name)
    setOpen(false)
    onSelect(city.id, city.name)
  }

  const clearSelection = () => {
    setSelected(null)
    setQuery('')
    setResults([])
  }

  return (
    <div className="city-search" ref={wrapperRef}>
      <div className="city-search-input-wrap">
        <input
          type="text"
          value={query}
          onChange={handleChange}
          onFocus={() => results.length > 0 && !selected && setOpen(true)}
          placeholder="Cerca città… (es. Bolzano)"
          className={`city-search-input${selected ? ' city-search-input--selected' : ''}`}
          autoComplete="off"
        />
        {loading && <span className="city-search-spinner" />}
        {selected && (
          <button className="city-search-clear" onClick={clearSelection} aria-label="Cancella">
            ×
          </button>
        )}
      </div>

      {open && (
        <ul className="city-dropdown">
          {results.map(c => (
            <li
              key={c.id}
              className={`city-option${c.id === cityId ? ' city-option--active' : ''}`}
              onMouseDown={() => handleSelect(c)}
            >
              <span className="city-option-name">{c.name}</span>
              <span className="city-option-id">ID {c.id}</span>
            </li>
          ))}
        </ul>
      )}

      {query.length >= 2 && !loading && results.length === 0 && !open && (
        <p className="city-no-results">Nessuna città trovata</p>
      )}
    </div>
  )
}
