import { useState } from 'react'
import ShoppingList from './components/ShoppingList'
import ResultsView from './components/ResultsView'
import CitySearch from './components/CitySearch'

const DEFAULT_CITY_ID   = 691
const DEFAULT_CITY_NAME = 'Bolzano'

export default function App() {
  const [items, setItems]         = useState([])
  const [cityId, setCityId]       = useState(DEFAULT_CITY_ID)
  const [cityName, setCityName]   = useState(DEFAULT_CITY_NAME)
  const [cityOpen, setCityOpen]   = useState(false)
  const [results, setResults]     = useState(null)
  const [loading, setLoading]     = useState(false)
  const [error, setError]         = useState(null)
  const [syncing, setSyncing]     = useState(false)
  const [syncMsg, setSyncMsg]     = useState(null)

  const handleSync = async () => {
    setSyncing(true)
    setSyncMsg(null)
    try {
      const res  = await fetch('/api/sync', { method: 'POST' })
      const data = await res.json()
      setSyncMsg(data.success ? 'Avviato — attendi ~30s poi cerca.' : (data.error ?? 'Errore'))
    } catch {
      setSyncMsg('Errore di rete')
    } finally {
      setSyncing(false)
    }
  }

  const handleCitySelect = (id, name) => {
    setCityId(id)
    setCityName(name)
    setCityOpen(false)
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
          <div className="sync-wrap">
            <button
              className="sync-btn"
              onClick={handleSync}
              disabled={syncing}
              title="Aggiorna offerte da PromoQui"
            >
              {syncing ? '⏳' : '🔄'}
            </button>
            {syncMsg && <span className="sync-msg">{syncMsg}</span>}
          </div>
        </div>
      </header>

      <main className="app-main">
        <div className="input-card">
          <div className="city-row">
            {!cityOpen ? (
              <div className="city-collapsed">
                <span className="city-collapsed-icon">📍</span>
                <span className="city-collapsed-name">{cityName}</span>
                <button
                  className="city-change-btn"
                  onClick={() => setCityOpen(true)}
                >
                  Cambia città
                </button>
              </div>
            ) : (
              <div className="city-expanded">
                <div className="city-row-inner">
                  <label className="city-label">Città</label>
                  <CitySearch cityId={cityId} onSelect={handleCitySelect} />
                </div>
                <button
                  className="city-cancel-btn"
                  onClick={() => setCityOpen(false)}
                >
                  Annulla
                </button>
              </div>
            )}
          </div>

          <ShoppingList items={items} onChange={setItems} cityId={cityId} />

          <button
            className="compare-btn"
            onClick={handleCompare}
            disabled={!canCompare}
          >
            {loading
              ? <><span className="spinner" /> Analisi in corso…</>
              : '🔍 Trova il miglior supermercato'}
          </button>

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
