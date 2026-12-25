// Pilih pelanggan di kasir warung (keranjang) dan di tagihan meja. Server: App\Support\Concerns\FindsCustomers.
export const customerPicker = () => ({
    member: null,          // { id, name, phone, points, debt }
    memberOpen: false,
    memberQuery: '',
    memberResults: [],
    memberHint: '',
    memberSearched: false, // hasil pencarian terakhir sudah datang (untuk menawarkan "pelanggan baru")
    newMember: null,       // { name, phone } saat menambah pelanggan baru

    openPicker() {
        this.memberOpen = true
        this.$nextTick(() => this.$refs.memberInput?.focus())
    },
    async searchMembers() {
        const q = this.memberQuery.trim()
        this.memberHint = ''
        this.memberSearched = false
        if (q.length < 2) return (this.memberResults = [])
        if (!navigator.onLine) {
            this.memberResults = []
            this.memberHint = 'Cari pelanggan butuh internet'
            return
        }
        const results = await this.$wire.searchMembers(q)
        if (q !== this.memberQuery.trim()) return   // sudah mengetik lagi: hasil ini kedaluwarsa
        this.memberResults = results
        this.memberSearched = true
    },
    pickMember(m) {
        this.member = m
        this.memberOpen = false
        this.memberQuery = ''
        this.memberResults = []
        this.memberSearched = false
        this.newMember = null
        this.memberHint = ''
    },
    // Yang sedang dicari jadi isian awal: nama, atau nomor HP kalau isinya angka
    startNewMember() {
        const q = this.memberQuery.trim()
        const isPhone = /^[\d\s+-]+$/.test(q)
        this.memberHint = ''
        this.newMember = { name: isPhone ? '' : q, phone: isPhone ? q : '' }
    },
    async saveNewMember() {
        const res = await this.$wire.addMember(this.newMember.name, this.newMember.phone)
        if (!res?.ok) return (this.memberHint = res?.message || 'Pelanggan gagal ditambahkan')
        this.pickMember(res.member)
    },
})
