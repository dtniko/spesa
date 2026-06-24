import { useState } from 'react'
import ShoppingList from './components/ShoppingList'
import ResultsView from './components/ResultsView'
import CitySearch from './components/CitySearch'

export default function App() {
  const [items, setItems]         = useState([])
  const [cityId, setCityId]       = useState(null)
  const [cityName, setCityName]   = useState('')
  const [results, setResults]     = useState(null)
  const [loading, setLoading]     = useState(false)
  const [error, setError]         = useState(null)

  const handleCitySelect = (id, name) => {
    setCityId(id)
    setCityName(name)
    setResults(null)
  }

  const canCompare = items.length > 0 && cityId !== null && !loading

  const handleCompare = async () => {
    if (!canCompare) return

    setLoading(true)
    setError(null)
    setResults(null)

    try {
      const res  = await fetch('/api/compare', {
        method:  'POST',
        headers: { 'Content-Type': 'application/json' },
        body:    JSON.stringify({ city_id: cityId, items }),
      })
      const data = await res.json()

      if (!res.ok || !data.success) {
        throw new Error(data.error || 'Errore nella risposta del server')
      }

      setResults(data)
    } catch (err) {
      setError(err.message)
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="app">
      <header className="app-header">
        <div className="header-inner">
          <span className="header-icon">🛒</span>
          <div>
            <h1>SpesaSmart</h1>
            <p>Trova il supermercato più conveniente per la tua lista della spesa</p>
          </div>
        </div>
      </header>

      <main className="app-main">
        <div className="input-card">
          <ShoppingList items={items} onChange={setItems} />

          <div className="city-row">
            <div className="city-row-inner">
              <label className="city-label">Città</label>
              <CitySearch cityId={cityId} onSelect={handleCitySelect} />
            </div>
            {!cityId && (
              <p className="city-required-hint">Seleziona una città per confrontare le offerte</p>
            )}
            {cityId && (
              <p className="city-selected-hint">
                Ricerca in <strong>{cityName}</strong>
                <span className="city-id-badge">ID {cityId}</span>
              </p>
            )}
          </div>

          <button
            className="compare-btn"
            onClick={handleCompare}
            disabled={!canCompare}
          >
            {loading
              ? <><span className="spinner" /> Analisi in corso…</>
              : '🔍 Trova il miglior supermercato'}
          </button>

          {!cityId && items.length > 0 && (
            <p className="compare-hint">↑ Cerca e seleziona una città per continuare</p>
          )}

          {loading && (
            <p className="loading-hint">
              Sto controllando le promozioni attive a {cityName}.
              La prima volta può richiedere qualche decina di secondi…
            </p>
          )}

          {error && (
            <div className="error-box">⚠️ {error}</div>
          )}
        </div>

        {results && <ResultsView results={results} items={items} />}
      </main>

      <footer className="app-footer">
        Dati PromoQui · Promozioni in tempo reale
      </footer>
    </div>
  )
}
