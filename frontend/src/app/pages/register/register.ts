import { Component } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { FormsModule } from '@angular/forms';
import { ApiService } from '../../services/api.service';

@Component({
  selector: 'app-register',
  standalone: true,
  imports: [FormsModule, RouterLink],
  templateUrl: './register.html',
  styleUrl: './register.scss',
})
export class Register {
  nombre = '';
  usuario = '';
  password = '';
  nombreCasa = '';
  errorMessage = '';
  showPassword = false;
  loading = false;

  constructor(
    private api: ApiService,
    private router: Router,
  ) {}

  handleRegister() {
    if (this.loading) return;
    if (!this.nombre.trim() || !this.usuario.trim() || !this.password || !this.nombreCasa.trim()) {
      this.errorMessage = 'Todos los campos son requeridos.';
      return;
    }
    if (this.password.length < 6) {
      this.errorMessage = 'La contraseña debe tener al menos 6 caracteres.';
      return;
    }

    this.errorMessage = '';
    this.loading = true;
    this.api
      .register({
        nombre: this.nombre.trim(),
        usuario: this.usuario.trim(),
        password: this.password,
        nombre_casa: this.nombreCasa.trim(),
      })
      .subscribe({
        next: (res) => {
          this.loading = false;
          this.api.setToken(res.token);
          this.router.navigate(['/home']);
        },
        error: (err) => {
          this.loading = false;
          this.errorMessage = err.error?.error || 'Error desconocido.';
        },
      });
  }
}
