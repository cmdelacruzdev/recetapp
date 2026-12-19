import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../services/api.service';

@Component({
  selector: 'app-forgot-password',
  standalone: true,
  imports: [FormsModule, RouterLink],
  templateUrl: './forgot-password.html',
  styleUrl: './forgot-password.scss',
})
export class ForgotPassword {
  email = '';
  submitted = false;
  errorMessage = '';
  loading = false;

  constructor(private api: ApiService) {}

  handleSubmit() {
    if (this.loading) return;
    if (!this.email.trim()) {
      this.errorMessage = 'Introduce tu email.';
      return;
    }

    this.loading = true;
    this.api.forgotPassword({ email: this.email }).subscribe({
      next: () => {
        this.loading = false;
        this.submitted = true;
        this.errorMessage = '';
      },
      error: (err) => {
        this.loading = false;
        this.errorMessage = err.error?.error || 'Error al enviar el email.';
      },
    });
  }
}
