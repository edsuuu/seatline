import EmbeddedPostgres from 'embedded-postgres'
const pg = new EmbeddedPostgres({ databaseDir: './pgdata', user: 'seatline', password: 'seatline', port: 4371, persistent: false, onLog: () => {}, onError: () => {} })
await pg.initialise()
await pg.start()
await pg.createDatabase('seatline')
console.log('PRONTO')
const parar = async () => { await pg.stop(); process.exit(0) }
process.on('SIGTERM', parar); process.on('SIGINT', parar)
setInterval(() => {}, 1000)
