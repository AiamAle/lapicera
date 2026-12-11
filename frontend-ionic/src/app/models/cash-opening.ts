export interface CashOpening {
  id: number;
  date: string;
  opening_amount: string;
  created_at: string;
  creator?: { id: number; name: string };
}
